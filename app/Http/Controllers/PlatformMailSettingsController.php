<?php

namespace App\Http\Controllers;

use App\Services\MailjetService;
use App\Services\SmsService;
use App\Support\DeliveryProviders;
use App\Support\DeliverySettings;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Services d'envoi de la plateforme : comptes email et SMS, compte principal, secours et tests.
 */
class PlatformMailSettingsController extends Controller
{
    private const NOUNS = ['mail' => 'service email', 'sms' => 'agrégateur SMS'];
    private const PRIMARY = ['mail' => 'le service email principal', 'sms' => 'l’agrégateur SMS principal'];

    public function edit()
    {
        $channels = [];
        foreach (DeliveryProviders::CHANNELS as $channel) {
            $settings = DeliverySettings::get($channel);
            $channels[$channel] = [
                'settings' => $settings,
                'providers' => DeliveryProviders::all($channel),
                'configured' => collect($settings['accounts'])->mapWithKeys(fn ($a) => [$a['id'] => DeliverySettings::configured($channel, $a)])->all(),
            ];
        }

        return view('platform.mail-settings', ['channels' => $channels]);
    }

    public function update(Request $request, string $channel)
    {
        $settings = DeliverySettings::get($channel);
        $ids = array_column($settings['accounts'], 'id');

        $rules = [
            'active' => 'nullable|boolean',
            'fallback' => 'nullable|boolean',
            'primary' => ['required', Rule::in($ids)],
            'accounts' => 'nullable|array',
        ];
        $attributes = [];
        foreach ($settings['accounts'] as $account) {
            $prefix = "accounts.{$account['id']}";
            $rules["$prefix.name"] = 'nullable|string|max:60';
            $rules["$prefix.enabled"] = 'nullable|boolean';
            foreach (DeliveryProviders::get($channel, $account['driver'])['fields'] as $field => [$label, $type, $options]) {
                $rule = ['nullable', match ($type) {
                    'email' => 'email',
                    'url' => 'url',
                    'number' => 'integer',
                    default => 'string',
                }];
                if ($type === 'select') {
                    $rule[] = Rule::in(array_map('strval', array_keys($options['choices'])));
                }
                $rule[] = 'max:' . ($options['max'] ?? ($type === 'textarea' ? 2000 : 255));
                $rules["$prefix.config.$field"] = $rule;
                $attributes["$prefix.config.$field"] = $label . ' (' . $account['name'] . ')';
                if ($type === 'secret') {
                    $rules["$prefix.config.remove_$field"] = 'nullable|boolean';
                }
            }
        }
        $validated = $request->validate($rules, [], $attributes);

        $accounts = [];
        foreach ($settings['accounts'] as $account) {
            $input = $validated['accounts'][$account['id']] ?? [];
            $account['name'] = trim((string) ($input['name'] ?? '')) ?: $account['name'];
            $account['enabled'] = $account['id'] === $validated['primary'] || !empty($input['enabled']);
            $account['config'] = DeliverySettings::mergeConfig($channel, $account, $input['config'] ?? []);
            $accounts[] = $account;
        }

        DeliverySettings::put($channel, [
            'active' => $channel === 'mail' ? true : !empty($validated['active']),
            'fallback' => !empty($validated['fallback']),
            'primary' => $validated['primary'],
            'accounts' => $accounts,
        ]);

        $primary = collect($accounts)->firstWhere('id', $validated['primary']);
        if ($channel === 'sms' && empty($validated['active'])) {
            return back()->with('warning', 'L’envoi de SMS est désactivé sur toute la plateforme.');
        }
        if (!DeliverySettings::configured($channel, $primary)) {
            return back()->with('warning', '« ' . $primary['name'] . ' » est ' . self::PRIMARY[$channel] . ' mais sa configuration est incomplète : les envois échoueront.');
        }

        return back()->with('success', 'Réglages enregistrés. « ' . $primary['name'] . ' » est ' . self::PRIMARY[$channel] . '.');
    }

    public function storeAccount(Request $request, string $channel)
    {
        $validated = $request->validate([
            'driver' => ['required', Rule::in(array_keys(DeliveryProviders::all($channel)))],
            'name' => 'nullable|string|max:60',
        ]);

        $settings = DeliverySettings::get($channel);
        $account = DeliverySettings::newAccount($channel, $validated['driver'], $validated['name'] ?? null);
        $settings['accounts'][] = $account;
        $settings['primary'] ??= $account['id'];
        DeliverySettings::put($channel, $settings);

        return redirect()->route('platform.mail-settings.edit', ['ouvrir' => $account['id']])->withFragment('compte-' . $account['id'])
            ->with('success', '« ' . $account['name'] . ' » ajouté. Renseignez sa configuration puis enregistrez.');
    }

    public function destroyAccount(string $channel, string $account)
    {
        $settings = DeliverySettings::get($channel);
        $target = collect($settings['accounts'])->firstWhere('id', $account);
        abort_unless($target, 404);
        if ($settings['primary'] === $account) {
            return back()->with('error', 'Choisissez un autre ' . self::NOUNS[$channel] . ' principal avant de supprimer « ' . $target['name'] . ' ».');
        }

        $settings['accounts'] = collect($settings['accounts'])->reject(fn ($a) => $a['id'] === $account)->values()->all();
        DeliverySettings::put($channel, $settings);

        return back()->with('success', '« ' . $target['name'] . ' » supprimé.');
    }

    public function test(Request $request, string $channel, MailjetService $mailer, SmsService $sms)
    {
        $validated = $request->validate([
            'test_account' => 'required|string',
            'test_to' => $channel === 'mail' ? 'required|email|max:255' : 'required|string|max:30',
        ], [], ['test_to' => $channel === 'mail' ? 'adresse de réception' : 'numéro de réception']);

        $account = DeliverySettings::account($channel, $validated['test_account']);
        abort_unless($account, 404);
        $name = $account['name'];
        $to = $validated['test_to'];

        if ($channel === 'mail') {
            $text = 'Cet email de test confirme que l’envoi fonctionne via ' . $name . '.';
            $html = '<p style="font-family:-apple-system,Helvetica,Arial,sans-serif;font-size:15px;color:#1d1d1f">' . e($text) . '</p>';
            $result = $mailer->sendWith($account, $to, $to, 'Email de test · ' . config('app.name'), $text, $html);
        } else {
            $result = $sms->sendWith($account, $to, 'SMS de test ' . config('app.name') . " : l'envoi via " . $name . ' fonctionne.', 'test-' . now()->timestamp);
        }

        $report = ['channel' => $channel, 'account' => $name, 'to' => $to, 'success' => (bool) ($result['success'] ?? false)];
        if (!$report['success']) {
            $report += \App\Support\DeliveryError::explain($channel, $account['driver'], $result, DeliverySettings::config($channel, $account));
        }

        return back()->withInput(['test_account' => $account['id'], 'test_channel' => $channel])->with('delivery_test', $report);
    }
}
