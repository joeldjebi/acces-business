<?php

namespace App\Http\Controllers;

use App\Services\MailjetService;
use App\Services\SmsService;
use App\Support\MailSettings;
use App\Support\SmsSettings;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Services d'envoi de la plateforme : emails (Mailjet / SMTP) et SMS (agrégateurs).
 */
class PlatformMailSettingsController extends Controller
{
    public function edit()
    {
        $sms = SmsSettings::get();

        return view('platform.mail-settings', [
            'settings' => MailSettings::get(),
            'envSmtp' => [
                'host' => config('mail.mailers.smtp.host'),
                'port' => config('mail.mailers.smtp.port'),
                'username' => config('mail.mailers.smtp.username'),
                'from_email' => config('mail.from.address'),
                'from_name' => config('mail.from.name'),
            ],
            'envMailjet' => [
                'api_key_public' => config('services.mailjet.api_key_public'),
                'has_private' => (bool) config('services.mailjet.api_key_private'),
                'from_email' => config('services.mailjet.from_email'),
                'from_name' => config('services.mailjet.from_name'),
            ],
            'mailjetConfigured' => MailSettings::mailjetConfigured(),
            'sms' => $sms,
            'smsFields' => SmsSettings::FIELDS,
            'smsLabels' => SmsSettings::LABELS,
            'smsConfigured' => collect(SmsSettings::PROVIDERS)->mapWithKeys(fn ($p) => [$p => SmsSettings::configured($p)])->all(),
            'smsEnv' => collect(SmsSettings::FIELDS)->map(fn ($fields) => collect($fields)->map(fn ($f) => $f[1] === 'secret' ? (config($f[2]) ? '••••••' : null) : config($f[2]))->all())->all(),
        ]);
    }

    public function update(Request $request)
    {
        $validated = $request->validate([
            'provider' => ['required', Rule::in(MailSettings::PROVIDERS)],
            'enabled' => 'nullable|array',
            'enabled.*' => 'nullable|boolean',
            'fallback' => 'nullable|boolean',
            'host' => 'nullable|string|max:255',
            'port' => 'nullable|integer|min:1|max:65535',
            'encryption' => ['nullable', Rule::in(['tls', 'ssl'])],
            'username' => 'nullable|string|max:255',
            'password' => 'nullable|string|max:255',
            'remove_password' => 'nullable|boolean',
            'from_email' => 'nullable|email|max:255',
            'from_name' => 'nullable|string|max:255',
            'mailjet_public' => 'nullable|string|max:255',
            'mailjet_private' => 'nullable|string|max:255',
            'remove_mailjet_private' => 'nullable|boolean',
            'mailjet_from_email' => 'nullable|email|max:255',
            'mailjet_from_name' => 'nullable|string|max:255',
        ]);

        $smtpUsed = $validated['provider'] === 'smtp' || !empty($validated['enabled']['smtp']);
        if ($smtpUsed && !($validated['host'] ?? null) && !config('mail.mailers.smtp.host')) {
            return back()->withInput()->withErrors(['host' => 'Indiquez le serveur SMTP.']);
        }

        MailSettings::save($validated);

        if ($validated['provider'] === 'mailjet' && !MailSettings::mailjetConfigured()) {
            return back()->with('warning', 'Mailjet est le service principal mais ses clés API sont manquantes : les emails ne partiront pas.');
        }

        return back()->with('success', 'Envoi des emails : ' . MailSettings::LABELS[$validated['provider']] . ' est le service principal. Envoyez un email de test pour vérifier.');
    }

    public function test(Request $request, MailjetService $mailer)
    {
        $validated = $request->validate([
            'test_email' => 'required|email|max:255',
            'test_provider' => ['nullable', Rule::in(MailSettings::PROVIDERS)],
        ]);

        $provider = $validated['test_provider'] ?? MailSettings::provider();
        $label = MailSettings::LABELS[$provider];
        $html = '<p style="font-family:-apple-system,Helvetica,Arial,sans-serif;font-size:15px;color:#1d1d1f">Cet email de test confirme que l’envoi fonctionne via ' . e($label) . '.</p>';
        $result = $mailer->sendWith($provider, $validated['test_email'], $validated['test_email'], 'Email de test · ' . config('app.name'), 'Cet email de test confirme que l’envoi fonctionne via ' . $label . '.', $html);

        return back()->with(
            $result['success'] ? 'success' : 'error',
            $result['success']
                ? 'Email de test envoyé à ' . $validated['test_email'] . ' via ' . $label . '.'
                : 'L’email de test n’a pas pu être envoyé via ' . $label . '. Vérifiez les paramètres puis réessayez.'
        );
    }

    public function updateSms(Request $request)
    {
        $rules = [
            'active' => 'nullable|boolean',
            'provider' => ['required', Rule::in(SmsSettings::PROVIDERS)],
            'fallback' => 'nullable|boolean',
            'providers' => 'nullable|array',
        ];
        foreach (SmsSettings::FIELDS as $p => $fields) {
            $rules["providers.$p.enabled"] = 'nullable|boolean';
            foreach ($fields as $field => [, $type]) {
                $rules["providers.$p.$field"] = $type === 'url' ? 'nullable|url|max:255' : 'nullable|string|max:255';
                if ($type === 'secret') {
                    $rules["providers.$p.remove_$field"] = 'nullable|boolean';
                }
            }
        }
        $rules['providers.mtarget.sender'] = 'nullable|string|max:11';
        $validated = $request->validate($rules, ['providers.mtarget.sender.max' => 'L’expéditeur MTarget doit faire 11 caractères maximum.']);

        SmsSettings::save($validated);

        if (empty($validated['active'])) {
            return back()->with('warning', 'L’envoi de SMS est désactivé sur toute la plateforme.');
        }
        if (!SmsSettings::configured($validated['provider'])) {
            return back()->with('warning', SmsSettings::LABELS[$validated['provider']] . ' est l’agrégateur principal mais sa configuration est incomplète : les SMS ne partiront pas.');
        }

        return back()->with('success', 'Envoi des SMS : ' . SmsSettings::LABELS[$validated['provider']] . ' est l’agrégateur principal. Envoyez un SMS de test pour vérifier.');
    }

    public function testSms(Request $request, SmsService $sms)
    {
        $validated = $request->validate([
            'test_phone' => 'required|string|max:30',
            'test_provider' => ['required', Rule::in(SmsSettings::PROVIDERS)],
        ]);

        $label = SmsSettings::LABELS[$validated['test_provider']];
        $result = $sms->sendWith($validated['test_provider'], $validated['test_phone'], 'SMS de test ' . config('app.name') . ' : l\'envoi via ' . $label . ' fonctionne.', 'test-' . now()->timestamp);

        return back()->with(
            $result['success'] ? 'success' : 'error',
            $result['success']
                ? 'SMS de test envoyé au ' . $validated['test_phone'] . ' via ' . $label . ' (1 SMS facturé par l’agrégateur).'
                : 'Le SMS de test n’a pas pu être envoyé via ' . $label . ' : ' . ($result['message'] ?? 'erreur inconnue')
        );
    }
}
