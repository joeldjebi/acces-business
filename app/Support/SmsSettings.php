<?php

namespace App\Support;

use App\Models\PlatformSetting;
use Illuminate\Support\Facades\Crypt;

/**
 * Agrégateurs SMS, définis par l'administrateur de la plateforme.
 *
 * Chaque agrégateur se configure dans la console (champs vides = valeurs du .env) et peut être activé ou non.
 * Le principal envoie tous les SMS ; si le secours est activé et qu'un envoi échoue, les autres agrégateurs actifs prennent le relais.
 * Pour ajouter un agrégateur : le déclarer dans PROVIDERS / FIELDS, puis ajouter son envoi dans SmsService.
 */
class SmsSettings
{
    public const KEY = 'sms_delivery';
    public const PROVIDERS = ['mtarget'];
    public const LABELS = ['mtarget' => 'MTarget'];

    /** Champs de chaque agrégateur : nom => [libellé, type, clé de config .env]. Les champs « secret » sont chiffrés. */
    public const FIELDS = [
        'mtarget' => [
            'url' => ['URL de l’API', 'url', 'services.mtarget.url'],
            'username' => ['Identifiant', 'text', 'services.mtarget.username'],
            'password' => ['Mot de passe', 'secret', 'services.mtarget.password'],
            'sender' => ['Expéditeur (11 caractères max.)', 'text', 'services.mtarget.sender'],
        ],
    ];

    private static function stored(): array
    {
        return PlatformSetting::get(self::KEY, []) ?: [];
    }

    public static function get(): array
    {
        $stored = self::stored();
        $provider = in_array($stored['provider'] ?? null, self::PROVIDERS, true) ? $stored['provider'] : self::PROVIDERS[0];

        $providers = [];
        foreach (self::PROVIDERS as $p) {
            $values = $stored['providers'][$p] ?? [];
            $row = ['enabled' => $p === $provider || !empty($values['enabled'])];
            foreach (self::FIELDS[$p] as $field => [, $type]) {
                $row[$field] = $type === 'secret' ? null : ($values[$field] ?? null);
                if ($type === 'secret') {
                    $row['has_' . $field] = !empty($values[$field]);
                }
            }
            $providers[$p] = $row;
        }

        return [
            // Interrupteur général : SMS activés sur la plateforme (activé par défaut, comme avant ce réglage).
            'active' => (bool) ($stored['active'] ?? true),
            'provider' => $provider,
            'fallback' => (bool) ($stored['fallback'] ?? false),
            'providers' => $providers,
        ];
    }

    public static function active(): bool
    {
        return self::get()['active'];
    }

    /** Ordre d'essai ; vide si les SMS sont désactivés. */
    public static function chain(): array
    {
        $settings = self::get();
        if (!$settings['active']) {
            return [];
        }

        $chain = [$settings['provider']];
        if ($settings['fallback']) {
            foreach (self::PROVIDERS as $p) {
                if ($p !== $settings['provider'] && $settings['providers'][$p]['enabled']) {
                    $chain[] = $p;
                }
            }
        }

        return $chain;
    }

    /** Configuration effective d'un agrégateur : console, sinon .env. */
    public static function config(string $provider): array
    {
        $values = self::stored()['providers'][$provider] ?? [];
        $config = [];
        foreach (self::FIELDS[$provider] ?? [] as $field => [, $type, $envKey]) {
            $value = $values[$field] ?? null;
            if ($type === 'secret') {
                $value = self::decrypt($value);
            }
            $config[$field] = ($value !== null && $value !== '') ? $value : config($envKey);
        }

        return $config;
    }

    /** Agrégateur prêt à envoyer (champs obligatoires renseignés). */
    public static function configured(string $provider): bool
    {
        $config = self::config($provider);

        return match ($provider) {
            'mtarget' => !empty($config['url']) && !empty($config['username']) && !empty($config['password']),
            default => false,
        };
    }

    public static function save(array $values): void
    {
        $current = self::stored();
        $provider = $values['provider'];

        $providers = [];
        foreach (self::PROVIDERS as $p) {
            $input = $values['providers'][$p] ?? [];
            $row = ['enabled' => $p === $provider || !empty($input['enabled'])];
            foreach (self::FIELDS[$p] as $field => [, $type]) {
                if ($type === 'secret') {
                    // Champ vide = on garde la valeur enregistrée ; case « effacer » = on la supprime.
                    $row[$field] = !empty($input['remove_' . $field])
                        ? null
                        : (!empty($input[$field]) ? Crypt::encryptString($input[$field]) : ($current['providers'][$p][$field] ?? null));
                } else {
                    $row[$field] = isset($input[$field]) && $input[$field] !== '' ? trim((string) $input[$field]) : null;
                }
            }
            $providers[$p] = $row;
        }

        PlatformSetting::put(self::KEY, [
            'active' => !empty($values['active']),
            'provider' => $provider,
            'fallback' => !empty($values['fallback']),
            'providers' => $providers,
        ]);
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
