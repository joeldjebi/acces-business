<?php

namespace App\Http\Controllers;

use App\Models\BillingInvoice;
use App\Models\CommunicationCreditBalance;
use App\Models\CommunicationPackage;
use App\Services\BillingPaymentService;
use App\Support\InvitationExperience;
use App\Support\SaasPlans;
use App\Support\SaasUsage;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SaasSettingsController extends Controller
{
    public function plans()
    {
        $organization = auth()->user()->organization;
        $settings = $organization->settings ?? [];
        $cycle = $settings['billing_cycle'] ?? 'monthly';

        return view('saas.plans', [
            'organization' => $organization,
            'plans' => SaasPlans::all(),
            'cycle' => $cycle,
            'quota' => SaasUsage::forOrganization($organization),
        ]);
    }

    public function updatePlan(Request $request, BillingPaymentService $payments)
    {
        $validated = $request->validate([
            'plan' => ['required', Rule::in(SaasPlans::keys())],
            'billing_cycle' => ['required', Rule::in(['monthly', 'yearly'])],
        ]);

        $organization = auth()->user()->organization;
        $plan = SaasPlans::get($validated['plan']);

        if (!SaasUsage::planCanCoverCurrentUsage($organization, $plan)) {
            return back()
                ->withErrors(['plan' => SaasUsage::planCoverageMessage($organization, $plan)])
                ->withInput();
        }

        if (($plan['currency'] ?? 'XOF') !== 'XOF') {
            return back()->withErrors(['plan' => 'Ce forfait ne peut pas être réglé en ligne pour le moment.'])->withInput();
        }

        // Le montant est toujours recalculé côté serveur à partir du forfait choisi.
        $payment = $payments->startSubscription($organization, $validated['plan'], $validated['billing_cycle']);

        if (!$payment['url']) {
            return back()->withErrors(['plan' => 'Le paiement en ligne est momentanément indisponible. Réessayez dans quelques instants.'])->withInput();
        }

        return redirect()->away($payment['url']);
    }

    public function billing()
    {
        $organization = auth()->user()->organization;
        $settings = $organization->settings ?? [];

        $invoices = BillingInvoice::forOrganization($organization->id)
            ->latest()
            ->take(12)
            ->get();

        return view('saas.billing', [
            'organization' => $organization,
            'plan' => SaasPlans::get($organization->plan),
            'billing' => $settings['billing'] ?? [],
            'cycle' => $settings['billing_cycle'] ?? 'monthly',
            'invoices' => $invoices,
        ]);
    }

    public function communications()
    {
        $organization = auth()->user()->organization;
        $settings = $organization->settings ?? [];

        return view('saas.communications', [
            'organization' => $organization,
            'packages' => CommunicationPackage::active()->orderBy('sort_order')->orderBy('channel')->get(),
            'balances' => CommunicationCreditBalance::forOrganization($organization->id)->get()->keyBy('channel'),
            'invoices' => BillingInvoice::forOrganization($organization->id)
                ->where('metadata->type', 'communication_credits')
                ->latest()
                ->take(10)
                ->get(),
            'channels' => $this->communicationChannels(),
            'reminderSettings' => $settings['response_reminders'] ?? [],
            // Modèles SMS : celui de la structure ou le modèle proposé, avec des valeurs d'exemple pour l'aperçu.
            'smsTemplates' => collect(\App\Support\SmsTemplates::TYPES)->map(fn ($type, $key) => [
                'label' => $type['label'],
                'default' => $type['default'],
                'current' => \App\Support\SmsTemplates::for($organization, $key),
                'customized' => \App\Support\SmsTemplates::isCustomized($organization, $key),
            ])->all(),
            'smsSample' => [
                'structure' => ($settings['branding']['brand_name'] ?? null) ?: $organization->name,
                'prenom' => 'Marie', 'nom' => 'Koffi', 'evenement' => 'Gala annuel des partenaires',
                'date' => now()->addDays(10)->format('d/m'), 'heure' => '19:00', 'lieu' => 'Hôtel Ivoire',
                'lien' => route('invitation.short', 'Ab3xK9mQ'), 'telephone' => '0700000000', 'mot_de_passe' => 'K7m2Qx9p',
            ],
        ]);
    }

    public function updateReminderSettings(Request $request)
    {
        $validated = $request->validate([
            'enabled' => ['nullable', 'boolean'],
            'time' => ['required', 'date_format:H:i'],
            'channel' => ['nullable', Rule::in(['email', 'sms', 'both'])],
        ]);

        $organization = auth()->user()->organization;
        $settings = $organization->settings ?? [];
        $settings['response_reminders'] = [
            'enabled' => $request->boolean('enabled'),
            'time' => $validated['time'] ?: '08:00',
            'channel' => $validated['channel'] ?? 'email',
        ];

        $organization->update(['settings' => $settings]);

        return back()->with('success', 'Planification des relances mise à jour.');
    }

    /** Enregistre un modèle SMS de la structure (ou revient au modèle proposé). */
    public function updateSmsTemplate(Request $request)
    {
        $validated = $request->validate([
            'type' => ['required', Rule::in(array_keys(\App\Support\SmsTemplates::TYPES))],
            'template' => 'nullable|string|max:480',
            'reset' => 'nullable|boolean',
        ]);

        \App\Support\SmsTemplates::save(auth()->user()->organization, $validated['type'], $request->boolean('reset') ? null : ($validated['template'] ?? null));

        return redirect()->to(route('saas.communications') . '#sms-templates')->with('success', $request->boolean('reset')
            ? 'Modèle « ' . \App\Support\SmsTemplates::TYPES[$validated['type']]['label'] . ' » remis au modèle proposé.'
            : 'Modèle « ' . \App\Support\SmsTemplates::TYPES[$validated['type']]['label'] . ' » enregistré.');
    }

    public function purchaseCommunicationCredits(Request $request, BillingPaymentService $payments)
    {
        $validated = $request->validate([
            'package_id' => ['required', Rule::exists('communication_packages', 'id')->where(fn ($query) => $query->where('is_active', true))],
            'quantity' => 'required|integer|min:1',
        ]);

        $organization = auth()->user()->organization;
        $package = CommunicationPackage::active()->findOrFail($validated['package_id']);
        $quantity = (int) $validated['quantity'];

        if ($quantity < $package->minimum_quantity) {
            return back()
                ->withErrors(['quantity' => 'La quantité minimale pour ce package est ' . $package->minimum_quantity . '.'])
                ->withInput();
        }

        if ($package->currency !== 'XOF') {
            return back()->withErrors(['package_id' => 'Ce package ne peut pas être réglé en ligne pour le moment.'])->withInput();
        }

        $payment = $payments->startCredits($organization, $package, $quantity, $this->communicationChannels()[$package->channel] ?? strtoupper($package->channel));

        if (!$payment['url']) {
            return back()->withErrors(['package_id' => 'Le paiement en ligne est momentanément indisponible. Réessayez dans quelques instants.'])->withInput();
        }

        return redirect()->away($payment['url']);
    }

    public function updateBilling(Request $request)
    {
        $validated = $request->validate([
            'billing_name' => 'required|string|max:255',
            'billing_email' => 'required|email|max:255',
            'billing_address' => 'nullable|string|max:500',
            'billing_city' => 'nullable|string|max:120',
            'billing_country' => 'nullable|string|max:120',
            'tax_number' => 'nullable|string|max:120',
            'currency' => ['required', Rule::in(['XOF', 'EUR', 'USD'])],
        ]);

        $organization = auth()->user()->organization;
        $settings = $organization->settings ?? [];
        $settings['billing'] = $validated;

        $organization->update(['settings' => $settings]);

        return back()->with('success', 'Informations de facturation mises à jour.');
    }

    public function branding()
    {
        $organization = auth()->user()->organization;
        $settings = $organization->settings ?? [];

        return view('saas.branding', [
            'organization' => $organization,
            'branding' => $settings['branding'] ?? [],
            'experience' => InvitationExperience::organization($organization),
            'platformExperience' => InvitationExperience::platform(),
            'templates' => InvitationExperience::templates(),
            'canUseCustomMusic' => InvitationExperience::canUseCustomMusic($organization),
            'customMusicDeniedReason' => InvitationExperience::customMusicDeniedReason($organization),
        ]);
    }

    public function updateBranding(Request $request)
    {
        $validated = $request->validate([
            'brand_name' => 'nullable|string|max:255',
            'primary_color' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'accent_color' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'logo' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:2048',
        ]);

        $organization = auth()->user()->organization;
        $settings = $organization->settings ?? [];
        $branding = $settings['branding'] ?? [];

        if ($request->hasFile('logo')) {
            $this->deleteOrganizationLogo($organization->logo);
            $organization->logo = $this->storeOrganizationLogo($request->file('logo'));
        }

        $branding['brand_name'] = $validated['brand_name'] ?: $organization->name;
        $branding['primary_color'] = $validated['primary_color'];
        $branding['accent_color'] = $validated['accent_color'];
        $settings['branding'] = $branding;

        $organization->settings = $settings;
        $organization->save();

        return back()->with('success', 'Branding mis à jour.');
    }

    public function updateInvitationExperience(Request $request)
    {
        $organization = auth()->user()->organization;
        $templates = array_keys(InvitationExperience::templates());

        $validated = $request->validate([
            'enabled' => 'nullable|boolean',
            'template' => ['required', Rule::in($templates)],
            'music_source' => ['required', Rule::in(InvitationExperience::MUSIC_SOURCES)],
            'music' => 'nullable|file|mimetypes:' . InvitationExperience::AUDIO_MIMETYPES . '|max:' . InvitationExperience::AUDIO_MAX_KB,
            'music_title' => 'nullable|string|max:120',
            'rights_confirmed' => 'nullable|boolean',
            'remove_music' => 'nullable|boolean',
        ]);

        $canUseCustomMusic = InvitationExperience::canUseCustomMusic($organization);
        if (!$canUseCustomMusic && ($validated['music_source'] === 'custom' || $request->hasFile('music'))) {
            return back()->withInput()->withErrors(['music_source' => InvitationExperience::customMusicDeniedReason($organization)]);
        }

        if ($request->hasFile('music') && !$request->boolean('rights_confirmed')) {
            return back()->withInput()->withErrors(['rights_confirmed' => 'Confirmez que vous disposez des droits de diffusion sur ce morceau.']);
        }

        $current = InvitationExperience::organization($organization);
        $music = $current['custom_music'];
        $title = $current['custom_music_title'];

        if ($request->boolean('remove_music')) {
            InvitationExperience::deleteMusic($music);
            $music = null;
            $title = null;
        }

        if ($request->hasFile('music')) {
            InvitationExperience::deleteMusic($music);
            $music = InvitationExperience::storeMusic($request->file('music'));
            $title = $validated['music_title'] ?: pathinfo($request->file('music')->getClientOriginalName(), PATHINFO_FILENAME);
        } elseif ($music && !empty($validated['music_title'])) {
            $title = $validated['music_title'];
        }

        if ($validated['music_source'] === 'custom' && !$music) {
            return back()->withInput()->withErrors(['music' => 'Ajoutez un fichier audio pour utiliser votre propre musique.']);
        }

        $settings = $organization->settings ?? [];
        $settings['invitation_experience'] = [
            'enabled' => $request->boolean('enabled'),
            'template' => $validated['template'],
            'music_source' => $validated['music_source'],
            'custom_music' => $music,
            'custom_music_title' => $music ? $title : null,
            'rights_confirmed_at' => $request->hasFile('music') ? now()->toIso8601String() : ($settings['invitation_experience']['rights_confirmed_at'] ?? null),
        ];
        $organization->update(['settings' => $settings]);

        return redirect()->to(route('saas.branding') . '#experience')->with('success', 'Expérience d’invitation mise à jour.');
    }

    private function storeOrganizationLogo(UploadedFile $logo): string
    {
        $directory = public_path('uploads/organizations');

        if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
            throw ValidationException::withMessages([
                'logo' => 'Le dossier public/uploads/organizations n’a pas pu être créé.',
            ]);
        }

        $extension = strtolower($logo->getClientOriginalExtension() ?: $logo->extension() ?: 'png');
        $filename = Str::random(40) . '.' . $extension;
        $path = 'uploads/organizations/' . $filename;

        $logo->move($directory, $filename);
        @chmod(public_path($path), 0664);

        if (!is_file(public_path($path))) {
            throw ValidationException::withMessages([
                'logo' => 'Le logo n’a pas pu être enregistré dans public/uploads/organizations.',
            ]);
        }

        return $path;
    }

    private function deleteOrganizationLogo(?string $path): void
    {
        if (!$path) {
            return;
        }

        $path = ltrim($path, '/');

        if (str_starts_with($path, 'uploads/')) {
            $fullPath = public_path($path);
            if (is_file($fullPath)) {
                @unlink($fullPath);
            }
            return;
        }

        if (str_starts_with($path, 'storage/')) {
            $path = substr($path, strlen('storage/'));
        }

        Storage::disk('public')->delete($path);
    }


    private function communicationChannels(): array
    {
        return [
            'sms' => 'SMS',
            'whatsapp' => 'WhatsApp',
            'email' => 'Email',
        ];
    }
}
