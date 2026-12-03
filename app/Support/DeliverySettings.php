<?php

namespace App\Support;

use App\Models\PlatformSetting;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;

/**
 * Comptes d'envoi configurés par l'administrateur de la plateforme, par canal (mail / sms).
 *
 * Stockage : { active, fallback, primary, accounts: [ {id, driver, name, enabled, env, config} ] }
 * - primary  : compte qui envoie en priorité (toujours actif) ;
 * - fallback : si l'envoi échoue, les autres comptes actifs sont essayés dans l'ordre de la liste ;
 * - active   : interrupteur général (utile pour couper tous les SMS) ;
 * - env      : compte historique dont les champs vides reprennent les valeurs du .env.
 * Les champs « secret » sont chiffrés.
 */
class DeliverySettings
{
    private const KEYS = ['mail' => 'mail_delivery', 'sms' => 'sms_delivery'];

    public static function get(string $channel): array
    {
        $stored = PlatformSetting::get(self::KEYS[$channel], []) ?: [];
        $data = isset($stored['accounts']) ? $stored : self::fromLegacy($channel, $stored);

        $accounts = collect($data['accounts'] ?? [])
            ->filter(fn ($a) => DeliveryProviders::get($channel, $a['driver'] ?? '') !== null)
            ->values()->all();
        $ids = array_column($accounts, 'id');
        $primary = in_array($data['primary'] ?? null, $ids, true) ? $data['primary'] : ($ids[0] ?? null);
        foreach ($accounts as &$account) {
            $account['enabled'] = $account['id'] === $primary || !empty($account['enabled']);
        }

        return [
            'active' => (bool) ($data['active'] ?? true),
            'fallback' => (bool) ($data['fallback'] ?? false),
            'primary' => $primary,
            'accounts' => $accounts,
        ];
    }

    public static function put(string $channel, array $data): void
    {
        PlatformSetting::put(self::KEYS[$channel], $data);
    }

    public static function account(string $channel, ?string $id): ?array
    {
        return collect(self::get($channel)['accounts'])->firstWhere('id', $id);
    }

    /** Comptes à essayer, dans l'ordre ; vide si le canal est coupé. */
    public static function chain(string $channel): array
    {
        $settings = self::get($channel);
        if (!$settings['active'] || !$settings['primary']) {
            return [];
        }

        $accounts = collect($settings['accounts']);
        $chain = [$accounts->firstWhere('id', $settings['primary'])];
        if ($settings['fallback']) {
            $chain = array_merge($chain, $accounts->where('id', '!=', $settings['primary'])->where('enabled', true)->values()->all());
        }

        return $chain;
    }

    /** Configuration effective d'un compte (secrets déchiffrés, valeurs .env pour les comptes historiques, valeurs par défaut). */
    public static function config(string $channel, array $account): array
    {
        $config = [];
        foreach (DeliveryProviders::get($channel, $account['driver'])['fields'] as $field => [, $type, $options]) {
            $value = $account['config'][$field] ?? null;
            if ($type === 'secret') {
                $value = self::decrypt($value);
            }
            if (($value === null || $value === '') && !empty($account['env']) && !empty($options['env'])) {
                $value = config($options['env']);
            }
            if (($value === null || $value === '') && isset($options['default'])) {
                $value = $options['default'];
            }
            $config[$field] = $value;
        }

        return $config;
    }

    /** Champs obligatoires renseignés. */
    public static function configured(string $channel, array $account): bool
    {
        $config = self::config($channel, $account);
        foreach (DeliveryProviders::get($channel, $account['driver'])['fields'] as $field => [, , $options]) {
            if (!empty($options['required']) && ($config[$field] === null || $config[$field] === '')) {
                return false;
            }
        }

        return true;
    }

    /** Libellés des champs obligatoires non renseignés. */
    public static function missingFields(string $channel, array $account): array
    {
        $config = self::config($channel, $account);
        $missing = [];
        foreach (DeliveryProviders::get($channel, $account['driver'])['fields'] as $field => [$label, , $options]) {
            if (!empty($options['required']) && ($config[$field] === null || $config[$field] === '')) {
                $missing[] = $label;
            }
        }

        return $missing;
    }

    /** Prépare la configuration saisie : secrets chiffrés, champ secret vide = valeur conservée. */
    public static function mergeConfig(string $channel, array $account, array $input): array
    {
        $config = $account['config'] ?? [];
        foreach (DeliveryProviders::get($channel, $account['driver'])['fields'] as $field => [, $type]) {
            if ($type === 'secret') {
                if (!empty($input['remove_' . $field])) {
                    $config[$field] = null;
                } elseif (isset($input[$field]) && $input[$field] !== '') {
                    $config[$field] = Crypt::encryptString((string) $input[$field]);
                }
            } else {
                $value = $input[$field] ?? null;
                $config[$field] = $value === null || $value === '' ? null : trim((string) $value);
            }
        }

        return $config;
    }

    public static function newAccount(string $channel, string $driver, ?string $name): array
    {
        return [
            'id' => Str::lower(Str::random(10)),
            'driver' => $driver,
            'name' => $name ?: DeliveryProviders::get($channel, $driver)['label'],
            'enabled' => false,
            'env' => false,
            'config' => [],
        ];
    }

    /** Valeur affichée en indication pour un champ vide d'un compte historique. */
    public static function envHint(array $account, array $options, string $type): ?string
    {
        if (empty($account['env']) || empty($options['env']) || !config($options['env'])) {
            return null;
        }

        return $type === 'secret' ? 'Valeur du .env' : (string) config($options['env']);
    }

    /** Conversion des réglages précédents (un seul compte par fournisseur) vers la liste de comptes. */
    private static function fromLegacy(string $channel, array $stored): array
    {
        if ($channel === 'mail') {
            $provider = in_array($stored['provider'] ?? null, ['mailjet', 'smtp'], true) ? $stored['provider'] : 'mailjet';
            $enabled = $stored['enabled'] ?? [$provider => true];

            return [
                'active' => true,
                'fallback' => (bool) ($stored['fallback'] ?? false),
                'primary' => $provider,
                'accounts' => [
                    ['id' => 'mailjet', 'driver' => 'mailjet', 'name' => 'Mailjet', 'enabled' => !empty($enabled['mailjet']), 'env' => true, 'config' => [
                        'api_key_public' => $stored['mailjet']['api_key_public'] ?? null,
                        'api_key_private' => $stored['mailjet']['api_key_private'] ?? null,
                        'from_email' => $stored['mailjet']['from_email'] ?? null,
                        'from_name' => $stored['mailjet']['from_name'] ?? null,
                    ]],
                    ['id' => 'smtp', 'driver' => 'smtp', 'name' => 'Serveur SMTP', 'enabled' => !empty($enabled['smtp']), 'env' => true, 'config' => [
                        'host' => $stored['host'] ?? null,
                        'port' => $stored['port'] ?? null,
                        'encryption' => $stored['encryption'] ?? null,
                        'username' => $stored['username'] ?? null,
                        'password' => $stored['password'] ?? null,
                        'from_email' => $stored['from_email'] ?? null,
                        'from_name' => $stored['from_name'] ?? null,
                    ]],
                ],
            ];
        }

        $mtarget = $stored['providers']['mtarget'] ?? [];

        return [
            'active' => (bool) ($stored['active'] ?? true),
            'fallback' => (bool) ($stored['fallback'] ?? false),
            'primary' => 'mtarget',
            'accounts' => [
                ['id' => 'mtarget', 'driver' => 'mtarget', 'name' => 'MTarget', 'enabled' => true, 'env' => true, 'config' => collect($mtarget)->only(['url', 'username', 'password', 'sender'])->all()],
            ],
        ];
    }

    private static function decrypt(?string $value): ?string
    {
        if (!$value) {
            return null;
        }
        try {
            return Crypt::decryptString($value);
        } catch (\Throwable) {
            return null;
        }
    }
}
