<?php

namespace App\Support;

use App\Models\Event;
use App\Models\Organization;
use App\Models\PlatformSetting;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Opening animation + music shown to invitees on the RSVP page.
 *
 * Resolution order: platform (templates, default music) -> organization (chosen template,
 * music source, custom track) -> event (optional override of template and music).
 * Custom music is a paid-plan capability and is re-checked every time it is resolved.
 */
class InvitationExperience
{
    public const SETTING_KEY = 'invitation_experience';

    public const TEMPLATES = [
        'classic' => [
            'name' => 'Classique',
            'description' => 'Enveloppe crème et cachet de cire : le rabat s’ouvre et la carte glisse hors de l’enveloppe.',
        ],
        'prestige' => [
            'name' => 'Prestige',
            'description' => 'Enveloppe noire liserée d’or, ouverture lente et reflets dorés.',
        ],
        'modern' => [
            'name' => 'Moderne',
            'description' => 'Une carte épurée qui se déplie comme un livret, sans enveloppe.',
        ],
    ];

    public const MUSIC_SOURCES = ['platform', 'custom', 'none'];

    public const AUDIO_MIMETYPES = 'audio/mpeg,audio/mp3,audio/mp4,audio/x-m4a,audio/aac,audio/ogg';

    public const AUDIO_MAX_KB = 8192;

    /** Animation importée par la structure pour un événement (vidéo d'intro). */
    public const VIDEO_MIMETYPES = 'video/mp4,video/webm,video/quicktime';

    public const VIDEO_MAX_KB = 51200;

    private const VIDEO_DIRECTORY = 'uploads/videos';

    private const MUSIC_DIRECTORY = 'uploads/music';

    public static function platform(): array
    {
        $stored = PlatformSetting::get(self::SETTING_KEY, []);
        $templates = [];

        foreach (self::TEMPLATES as $key => $template) {
            $templates[$key] = [
                'enabled' => (bool) ($stored['templates'][$key]['enabled'] ?? true),
                'name' => trim((string) ($stored['templates'][$key]['name'] ?? '')) ?: $template['name'],
                'description' => trim((string) ($stored['templates'][$key]['description'] ?? '')) ?: $template['description'],
            ];
        }

        $default = $stored['default_template'] ?? 'classic';

        return [
            'enabled' => (bool) ($stored['enabled'] ?? true),
            'default_template' => isset($templates[$default]) ? $default : 'classic',
            'templates' => $templates,
            'music' => $stored['music'] ?? null,
            'music_title' => $stored['music_title'] ?? null,
        ];
    }

    /** Templates the platform currently offers, keyed by template key. */
    public static function templates(): array
    {
        return array_filter(self::platform()['templates'], fn ($t) => $t['enabled']);
    }

    public static function organization(?Organization $organization): array
    {
        $platform = self::platform();
        $stored = ($organization?->settings ?? [])['invitation_experience'] ?? [];
        $template = $stored['template'] ?? $platform['default_template'];

        return [
            'enabled' => (bool) ($stored['enabled'] ?? true),
            'template' => $template,
            'music_source' => in_array($stored['music_source'] ?? null, self::MUSIC_SOURCES, true) ? $stored['music_source'] : 'platform',
            'custom_music' => $stored['custom_music'] ?? null,
            'custom_music_title' => $stored['custom_music_title'] ?? null,
        ];
    }

    /** Custom music requires a plan that includes it AND a settled, non-expired subscription. */
    public static function canUseCustomMusic(?Organization $organization): bool
    {
        return $organization !== null
            && SaasPlans::allows(SaasPlans::get($organization->plan), 'custom_music')
            && SaasUsage::hasPaidSubscription($organization);
    }

    public static function customMusicDeniedReason(?Organization $organization): ?string
    {
        if (self::canUseCustomMusic($organization)) {
            return null;
        }

        if (!SaasPlans::allows(SaasPlans::get($organization?->plan), 'custom_music')) {
            return 'Votre forfait n’inclut pas la musique personnalisée.';
        }

        return 'La musique personnalisée est réservée aux abonnements payés et en cours de validité.';
    }

    /**
     * Final experience for an event's RSVP page, or null when no animation should play.
     */
    public static function forEvent(Event $event): ?array
    {
        $platform = self::platform();
        if (!$platform['enabled']) {
            return null;
        }

        $event->loadMissing('organization');
        $organization = $event->organization;
        $orgSettings = self::organization($organization);
        $choice = self::eventChoice($event);
        $templates = self::templates();

        $template = $choice['template'] === 'inherit'
            ? ($orgSettings['enabled'] ? $orgSettings['template'] : 'none')
            : $choice['template'];

        // Animation vidéo importée pour l'événement (option payante, revérifiée ici).
        $useVideo = $template === 'video' && $choice['video'] && self::canUseCustomMusic($organization);
        if ($template === 'video' && !$useVideo) {
            $template = 'inherit';
        }

        if ($template === 'none' || ($templates === [] && !$useVideo)) {
            return null;
        }

        if (!$useVideo && !isset($templates[$template])) {
            $template = isset($templates[$platform['default_template']]) ? $platform['default_template'] : array_key_first($templates);
        }

        $source = $choice['music'] === 'inherit' ? $orgSettings['music_source'] : $choice['music'];
        if ($source === 'custom' && (!self::canUseCustomMusic($organization) || !$orgSettings['custom_music'])) {
            $source = 'platform';
        }
        if ($source === 'event' && (!self::canUseCustomMusic($organization) || !$choice['music_file'])) {
            $source = 'platform';
        }

        $music = match ($source) {
            'none' => null,
            'event' => ['type' => 'file', 'url' => self::musicUrl($choice['music_file']), 'title' => $choice['music_title'] ?: 'Musique de l’événement'],
            'custom' => ['type' => 'file', 'url' => self::musicUrl($orgSettings['custom_music']), 'title' => $orgSettings['custom_music_title']],
            default => $platform['music']
                ? ['type' => 'file', 'url' => self::musicUrl($platform['music']), 'title' => $platform['music_title']]
                : ['type' => 'synth', 'url' => null, 'title' => 'Mélodie de la plateforme'],
        };

        $presentation = self::presentation($useVideo ? 'video' : $template, $music, $organization);
        if ($useVideo) {
            $presentation['video'] = self::videoUrl($choice['video']);
        }

        return $presentation;
    }

    /** Experience used by the configuration previews (branding page, platform page). */
    public static function preview(string $template, ?Organization $organization, ?array $music): array
    {
        return self::presentation($template, $music, $organization);
    }

    public static function eventChoice(Event $event): array
    {
        $stored = $event->invitation_experience ?? [];

        return [
            'template' => $stored['template'] ?? 'inherit',
            'music' => $stored['music'] ?? 'inherit',
            'video' => $stored['video'] ?? null,
            'music_file' => $stored['music_file'] ?? null,
            'music_title' => $stored['music_title'] ?? null,
        ];
    }

    /** Allowed values for the per-event selector. */
    public static function eventTemplateOptions(): array
    {
        return array_merge(['inherit', 'none', 'video'], array_keys(self::TEMPLATES));
    }

    public static function eventMusicOptions(): array
    {
        return ['inherit', 'platform', 'custom', 'event', 'none'];
    }

    /**
     * Normalizes the event form input and enforces the paid-plan rule for custom music.
     */
    public static function sanitizeEventChoice(?array $input, ?Organization $organization, ?Event $event = null, ?\Illuminate\Http\Request $request = null): ?array
    {
        if ($input === null) {
            return null;
        }

        $template = in_array($input['template'] ?? 'inherit', self::eventTemplateOptions(), true) ? ($input['template'] ?? 'inherit') : 'inherit';
        $music = in_array($input['music'] ?? 'inherit', self::eventMusicOptions(), true) ? ($input['music'] ?? 'inherit') : 'inherit';
        $current = $event ? self::eventChoice($event) : ['video' => null, 'music_file' => null, 'music_title' => null];
        $video = $current['video'];
        $musicFile = $current['music_file'];
        $musicTitle = trim((string) ($input['music_title'] ?? $current['music_title'] ?? '')) ?: null;

        $videoUpload = $request?->file('invitation_video');
        $musicUpload = $request?->file('invitation_music');

        if ($videoUpload || $musicUpload || in_array($template, ['video'], true) || in_array($music, ['custom', 'event'], true)) {
            if (!self::canUseCustomMusic($organization)) {
                $isVideo = $videoUpload || $template === 'video';
                throw ValidationException::withMessages([
                    $isVideo ? 'invitation_video' : 'invitation_experience.music' => $isVideo
                        ? 'Les animations personnalisées sont réservées aux abonnements payés et en cours de validité.'
                        : (self::customMusicDeniedReason($organization) ?? 'Option réservée aux forfaits payants.'),
                ]);
            }
        }

        // Fichiers importés directement depuis l'étape de l'événement.
        if ($videoUpload || $musicUpload) {
            \Illuminate\Support\Facades\Validator::make($request->all(), [
                'invitation_video' => 'nullable|file|mimetypes:' . self::VIDEO_MIMETYPES . '|max:' . self::VIDEO_MAX_KB,
                'invitation_music' => 'nullable|file|mimetypes:' . self::AUDIO_MIMETYPES . '|max:' . self::AUDIO_MAX_KB,
                'invitation_music_rights' => $musicUpload ? 'accepted' : 'nullable',
            ], [
                'invitation_video.mimetypes' => 'La vidéo doit être au format MP4, WebM ou MOV.',
                'invitation_video.max' => 'La vidéo ne doit pas dépasser 50 Mo.',
                'invitation_music.mimetypes' => 'La musique doit être au format MP3, M4A ou OGG.',
                'invitation_music.max' => 'La musique ne doit pas dépasser 8 Mo.',
                'invitation_music_rights.accepted' => 'Confirmez que vous disposez des droits de diffusion de ce morceau.',
            ])->validate();
        }

        if ($videoUpload) {
            self::deleteVideo($video);
            $video = self::storeVideo($videoUpload);
            $template = 'video';
        }

        if ($musicUpload) {
            self::deleteMusic($musicFile);
            $musicFile = self::storeMusic($musicUpload);
            $musicTitle = $musicTitle ?: pathinfo($musicUpload->getClientOriginalName(), PATHINFO_FILENAME);
            $music = 'event';
        }

        if ($template === 'video' && !$video) {
            throw ValidationException::withMessages(['invitation_video' => 'Importez la vidéo de votre animation.']);
        }

        if ($music === 'event' && !$musicFile) {
            throw ValidationException::withMessages(['invitation_music' => 'Importez le morceau de musique de l’événement.']);
        }

        if ($music === 'custom' && !self::organization($organization)['custom_music']) {
            throw ValidationException::withMessages([
                'invitation_experience.music' => 'Ajoutez d’abord votre musique dans Branding › Expérience d’invitation.',
            ]);
        }

        return array_filter([
            'template' => $template,
            'music' => $music,
            'video' => $video,
            'music_file' => $musicFile,
            'music_title' => $musicFile ? $musicTitle : null,
        ], fn ($value) => $value !== null);
    }

    public static function storeVideo(UploadedFile $file): string
    {
        $directory = public_path(self::VIDEO_DIRECTORY);
        if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
            throw ValidationException::withMessages(['invitation_video' => 'La vidéo n’a pas pu être enregistrée.']);
        }

        $extension = strtolower($file->getClientOriginalExtension() ?: $file->extension() ?: 'mp4');
        $extension = in_array($extension, ['mp4', 'webm', 'mov'], true) ? $extension : 'mp4';
        $filename = Str::random(40) . '.' . $extension;
        $file->move($directory, $filename);
        @chmod($directory . '/' . $filename, 0664);

        return $filename;
    }

    public static function deleteVideo(?string $filename): void
    {
        if ($filename && preg_match('/^[A-Za-z0-9._-]+$/', $filename)) {
            $path = public_path(self::VIDEO_DIRECTORY . '/' . $filename);
            if (is_file($path)) {
                @unlink($path);
            }
        }
    }

    public static function videoPath(string $filename): string
    {
        return public_path(self::VIDEO_DIRECTORY . '/' . $filename);
    }

    public static function videoUrl(?string $filename): ?string
    {
        return $filename ? route('media.video', $filename) : null;
    }

    public static function storeMusic(UploadedFile $file): string
    {
        $directory = public_path(self::MUSIC_DIRECTORY);
        if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
            throw ValidationException::withMessages(['music' => 'Le dossier des musiques n’a pas pu être créé.']);
        }

        $extension = strtolower($file->getClientOriginalExtension() ?: $file->extension() ?: 'mp3');
        $extension = in_array($extension, ['mp3', 'm4a', 'aac', 'ogg', 'mp4'], true) ? $extension : 'mp3';
        $filename = Str::random(40) . '.' . $extension;
        $file->move($directory, $filename);
        @chmod($directory . '/' . $filename, 0664);

        return $filename;
    }

    public static function deleteMusic(?string $filename): void
    {
        if ($filename && preg_match('/^[A-Za-z0-9._-]+$/', $filename)) {
            $path = public_path(self::MUSIC_DIRECTORY . '/' . $filename);
            if (is_file($path)) {
                @unlink($path);
            }
        }
    }

    public static function musicPath(string $filename): string
    {
        return public_path(self::MUSIC_DIRECTORY . '/' . $filename);
    }

    public static function musicUrl(?string $filename): ?string
    {
        return $filename ? route('media.music', $filename) : null;
    }

    private static function presentation(string $template, ?array $music, ?Organization $organization): array
    {
        $branding = ($organization?->settings ?? [])['branding'] ?? [];
        $validHex = fn ($value, $fallback) => is_string($value) && preg_match('/^#[0-9A-Fa-f]{6}$/', $value) ? $value : $fallback;

        return [
            'template' => $template,
            'music' => $music,
            'brand' => $branding['brand_name'] ?? $organization?->name ?? 'Accès Business',
            'logo' => EventMedia::storageUrl($organization?->logo),
            'primary' => $validHex($branding['primary_color'] ?? null, '#171713'),
            'accent' => $validHex($branding['accent_color'] ?? null, '#b98943'),
        ];
    }
}
