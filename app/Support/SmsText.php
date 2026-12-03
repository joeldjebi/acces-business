<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Mise en forme des SMS pour qu'un message = 1 SMS = 1 crédit.
 *
 * Un SMS fait 160 caractères seulement s'il reste dans l'alphabet GSM 03.38 (GSM-7).
 * Un seul caractère hors de cet alphabet (ê, ç, ’, emoji…) bascule tout le message en Unicode,
 * limité à 70 caractères. On convertit donc ces caractères, puis on limite à 159.
 */
class SmsText
{
    public const MAX = 159;

    /** Alphabet GSM-7 de base (1 caractère = 1 unité). */
    private const GSM_BASIC = "@£\$¥èéùìòÇ\nØø\rÅåΔ_ΦΓΛΩΠΨΣΘΞÆæßÉ !\"#¤%&'()*+,-./0123456789:;<=>?¡ABCDEFGHIJKLMNOPQRSTUVWXYZÄÖÑÜ§¿abcdefghijklmnopqrstuvwxyzäöñüà";

    /** Extension GSM-7 : comptent pour 2 unités. */
    private const GSM_EXTENDED = '^{}\\[~]|€';

    /** Remplacements des caractères courants hors GSM-7. */
    private const REPLACEMENTS = [
        'ê' => 'e', 'ë' => 'e', 'Ê' => 'E', 'Ë' => 'E', 'È' => 'E',
        'â' => 'a', 'á' => 'a', 'ã' => 'a', 'Â' => 'A', 'À' => 'A', 'Á' => 'A',
        'î' => 'i', 'ï' => 'i', 'í' => 'i', 'Î' => 'I', 'Ï' => 'I',
        'ô' => 'o', 'ó' => 'o', 'õ' => 'o', 'Ô' => 'O',
        'û' => 'u', 'ú' => 'u', 'Û' => 'U', 'Ù' => 'U',
        'ç' => 'c', 'ÿ' => 'y', 'œ' => 'oe', 'Œ' => 'OE',
        '’' => "'", '‘' => "'", '‚' => "'", '´' => "'", '`' => "'",
        '“' => '"', '”' => '"', '«' => '"', '»' => '"', '„' => '"',
        '–' => '-', '—' => '-', '…' => '...', '•' => '-', '·' => '-',
        "\u{00A0}" => ' ', "\u{202F}" => ' ', "\t" => ' ',
    ];

    /** Convertit le texte en alphabet GSM-7 (les caractères inconnus restants sont retirés). */
    public static function gsm(string $text): string
    {
        $text = strtr($text, self::REPLACEMENTS);
        $out = '';
        foreach (mb_str_split($text) as $char) {
            if (mb_strpos(self::GSM_BASIC, $char) !== false || mb_strpos(self::GSM_EXTENDED, $char) !== false) {
                $out .= $char;
                continue;
            }
            // Dernier recours : lettre sans accent, sinon le caractère est retiré.
            $ascii = Str::ascii($char);
            $out .= preg_match('/^[\x20-\x7E]+$/', $ascii) ? $ascii : '';
        }

        return trim(preg_replace('/ {2,}/', ' ', $out));
    }

    /** Longueur facturée en GSM-7 (les caractères d'extension comptent double). */
    public static function length(string $text): int
    {
        $length = 0;
        foreach (mb_str_split($text) as $char) {
            $length += mb_strpos(self::GSM_EXTENDED, $char) !== false ? 2 : 1;
        }

        return $length;
    }

    /**
     * Remplit un modèle ({prenom}, {evenement}, {lien}…) et garantit au plus 159 caractères.
     * Si c'est trop long, les variables « raccourcissables » sont tronquées dans l'ordre donné ;
     * le lien n'est jamais coupé.
     */
    public static function render(string $template, array $vars, array $shrinkable = ['evenement', 'structure', 'lieu', 'prenom', 'nom'], int $max = self::MAX): string
    {
        $vars = array_map(fn ($value) => self::gsm((string) $value), $vars);
        $template = self::gsm($template);
        $fill = fn (array $values) => self::gsm(preg_replace_callback('/\{(\w+)\}/', fn ($m) => array_key_exists($m[1], $values) ? $values[$m[1]] : $m[0], $template));

        $text = $fill($vars);
        foreach ($shrinkable as $key) {
            $excess = self::length($text) - $max;
            if ($excess <= 0) {
                break;
            }
            if (!isset($vars[$key]) || !str_contains($template, '{' . $key . '}')) {
                continue;
            }
            $current = $vars[$key];
            $keep = max(3, mb_strlen($current) - $excess - 1);
            $vars[$key] = $keep < mb_strlen($current) ? rtrim(mb_substr($current, 0, $keep)) . '.' : $current;
            $text = $fill($vars);
        }

        // Filet de sécurité : coupe le texte autour du lien, jamais le lien lui-même.
        if (self::length($text) > $max) {
            $link = $vars['lien'] ?? null;
            if ($link && str_contains($text, $link)) {
                $rest = trim(str_replace($link, '', $text));
                $room = $max - self::length($link) - 1;
                $text = rtrim(self::cut($rest, max(0, $room))) . ' ' . $link;
            } else {
                $text = self::cut($text, $max);
            }
        }

        return $text;
    }

    /** Coupe à $max unités GSM sans casser un caractère d'extension. */
    public static function cut(string $text, int $max): string
    {
        $out = '';
        foreach (mb_str_split($text) as $char) {
            if (self::length($out . $char) > $max) {
                break;
            }
            $out .= $char;
        }

        return $out;
    }
}
