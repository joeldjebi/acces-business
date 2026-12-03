<?php

namespace App\Support;

/**
 * Traduit l'échec d'un envoi (email ou SMS) en explication lisible pour l'administrateur de la plateforme,
 * avec la cause probable et le détail technique renvoyé par le fournisseur.
 */
class DeliveryError
{
    /**
     * @param array $result résultat d'envoi : message, error (texte ou tableau), http_code, code
     * @param array $config configuration effective du compte (pour citer le serveur / port)
     * @return array{cause: string, hint: ?string, detail: ?string}
     */
    public static function explain(string $channel, string $driver, array $result, array $config = []): array
    {
        $detail = self::flatten($result['error'] ?? null);
        $http = (int) ($result['http_code'] ?? 0);
        $raw = mb_strtolower($detail ?? '');
        $server = trim(($config['host'] ?? '') . (!empty($config['port']) ? ':' . $config['port'] : ''), ':');

        if (str_starts_with($raw, 'missing_config:')) {
            return self::make('Configuration incomplète', 'Champ(s) à renseigner : ' . trim(substr($detail, strlen('missing_config:'))) . '.', null);
        }

        if ($channel === 'sms') {
            return self::sms($driver, $result, $raw, $detail, $http);
        }

        // ---------- Emails ----------
        $match = fn (array $needles) => collect($needles)->contains(fn ($n) => str_contains($raw, $n));

        if ($match(['535', 'authentication failed', 'failed to authenticate', 'incorrect authentication', 'invalid credentials', 'username and password not accepted'])) {
            return self::make('Identifiant ou mot de passe refusé', 'Vérifiez l’identifiant (adresse complète, ex. no-reply@accesbusiness.com) et le mot de passe de la boîte mail.', $detail);
        }
        if ($match(['getaddrinfo', 'php_network_getaddresses', 'name or service not known', 'could not resolve host', 'nodename nor servname'])) {
            return self::make('Serveur introuvable', 'Le nom du serveur' . ($server ? ' « ' . ($config['host'] ?? '') . ' »' : '') . ' n’existe pas : vérifiez son orthographe (ex. mail.accesbusiness.com).', $detail);
        }
        if ($match(['did not match expected cn', 'certificate verify failed', 'hostname mismatch'])) {
            // Hébergeurs mutualisés (LWS, o2switch…) : le certificat est au nom du serveur réel, pas du domaine du client.
            $host = $config['host'] ?? '';
            $real = $host ? @gethostbyaddr((string) @gethostbyname($host)) : null;
            $suggest = $real && $real !== $host && !filter_var($real, FILTER_VALIDATE_IP) ? rtrim($real, '.') : null;

            return self::make('Certificat du serveur au nom d’un autre domaine', $suggest
                ? 'Le serveur « ' . $host . ' » présente le certificat de son hébergeur. Indiquez plutôt « ' . $suggest . ' » comme serveur.'
                : 'Indiquez le nom de serveur fourni par l’hébergeur (celui du certificat), pas celui de votre domaine.', $detail);
        }
        if ($match(['ssl', 'tls', 'certificate', 'wrong version number', 'crypto', 'handshake'])) {
            return self::make('Problème de connexion sécurisée', 'Le port et la sécurité ne correspondent pas : SSL avec le port 465, ou Automatique (STARTTLS) avec le port 587.', $detail);
        }
        if ($match(['connection refused', 'timed out', 'timeout', 'could not be established', 'unable to connect', 'connection could not', 'network is unreachable', 'connection: '])) {
            return self::make('Serveur injoignable', 'Impossible de joindre ' . ($server ?: 'le fournisseur') . ' : vérifiez le serveur et le port, ou un pare-feu qui bloque la sortie depuis le serveur.', $detail);
        }
        if ($match(['sender address rejected', 'not owned by user', 'sender is not', 'not a valid sender', 'sender not allowed', 'from address', '553', 'sender domain', 'is not validated'])) {
            return self::make('Adresse d’expédition refusée', $driver === 'smtp'
                ? 'L’adresse d’expédition doit être celle de la boîte utilisée (ou un alias autorisé), ex. no-reply@accesbusiness.com.'
                : 'Déclarez et validez cette adresse d’expédition (ou son domaine) dans votre compte ' . (DeliveryProviders::get('mail', $driver)['label'] ?? $driver) . '.', $detail);
        }
        if ($match(['recipient address rejected', 'user unknown', 'mailbox unavailable', 'no such user', '550 5.1.1'])) {
            return self::make('Destinataire refusé', 'L’adresse de réception n’existe pas ou refuse les messages.', $detail);
        }
        if ($match(['spam', '554', 'blocked', 'blacklist', 'policy'])) {
            return self::make('Message bloqué par le serveur', 'Le serveur a refusé le message (filtre anti-spam ou limite d’envoi). Réessayez plus tard ou contactez l’hébergeur.', $detail);
        }
        if ($http === 401 || $http === 403 || $match(['api key', 'unauthorized', 'forbidden', 'invalid key'])) {
            return self::make('Clé API refusée', 'La clé API est invalide, expirée ou n’a pas le droit d’envoyer : vérifiez-la dans le compte du fournisseur.', $detail);
        }
        if ($http === 429) {
            return self::make('Limite d’envoi atteinte', 'Le fournisseur limite le nombre d’envois : réessayez dans quelques minutes ou augmentez votre forfait.', $detail);
        }
        if ($http >= 500) {
            return self::make('Fournisseur indisponible', 'Le service du fournisseur rencontre un problème (erreur ' . $http . '). Réessayez plus tard.', $detail);
        }
        if ($http >= 400) {
            return self::make('Envoi refusé par le fournisseur', 'Le fournisseur a refusé la requête (erreur ' . $http . ') : voir le détail ci-dessous.', $detail);
        }

        return self::make('Envoi impossible', 'Le fournisseur n’a pas accepté l’email.', $detail);
    }

    private static function sms(string $driver, array $result, string $raw, ?string $detail, int $http): array
    {
        if ($result['invalid'] ?? false) {
            return self::make('Numéro invalide', 'Saisissez un numéro complet, ex. 07 00 00 00 00 ou +225 07 00 00 00 00.', null);
        }
        if (str_contains($raw, 'désactivé') || str_contains($result['message'] ?? '', 'désactivé')) {
            return self::make('SMS désactivés', 'Activez « SMS activés » sur cette page.', null);
        }

        if ($driver === 'mtarget' && isset($result['code']) && $result['code'] !== 0 && $result['code'] !== -99) {
            // Codes documentés par MTarget ; les autres sont affichés tels quels.
            $known = [-2 => 'Numéro refusé par MTarget', -11 => 'Crédit MTarget épuisé'];
            $hints = [-2 => 'Le numéro est invalide ou non couvert.', -11 => 'Rechargez votre compte MTarget.'];
            $code = (int) $result['code'];

            return self::make($known[$code] ?? 'Refusé par MTarget (code ' . $code . ')', $hints[$code] ?? 'Consultez la documentation MTarget pour ce code.', $detail);
        }

        if (str_starts_with($raw, 'connection:') || str_contains($raw, 'timed out') || str_contains($raw, 'could not resolve')) {
            return self::make('Agrégateur injoignable', 'Vérifiez l’URL de l’API et la connexion du serveur.', $detail);
        }
        if ($http === 401 || $http === 403) {
            return self::make('Identifiants refusés', 'Vérifiez la clé API, l’identifiant ou le mot de passe de l’agrégateur.', $detail);
        }
        if (str_contains($raw, 'credit') || str_contains($raw, 'balance') || str_contains($raw, 'solde') || $http === 402) {
            return self::make('Crédit épuisé chez l’agrégateur', 'Rechargez le compte chez le fournisseur.', $detail);
        }
        if ($http === 429) {
            return self::make('Limite d’envoi atteinte', 'Réessayez dans quelques minutes.', $detail);
        }
        if ($http >= 500) {
            return self::make('Agrégateur indisponible', 'Erreur ' . $http . ' chez le fournisseur. Réessayez plus tard.', $detail);
        }
        if ($http >= 400) {
            return self::make('Envoi refusé par l’agrégateur', 'Erreur ' . $http . ' : voir le détail ci-dessous (expéditeur, numéro, format).', $detail);
        }

        return self::make('Envoi impossible', 'L’agrégateur n’a pas accepté le SMS.', $detail);
    }

    private static function make(string $cause, ?string $hint, ?string $detail): array
    {
        return ['cause' => $cause, 'hint' => $hint, 'detail' => $detail ? mb_strimwidth($detail, 0, 400, '…') : null];
    }

    /** Détail technique en une ligne (tableaux JSON des API compris). */
    private static function flatten(mixed $error): ?string
    {
        if ($error === null || $error === '') {
            return null;
        }
        if (is_array($error)) {
            // Mailjet : Messages[0].Errors[0].ErrorMessage ou ErrorMessage à la racine.
            $message = data_get($error, 'Messages.0.Errors.0.ErrorMessage') ?? data_get($error, 'ErrorMessage') ?? data_get($error, 'message');
            $code = data_get($error, 'Messages.0.Errors.0.ErrorCode') ?? data_get($error, 'ErrorCode');
            $error = $message ? ($code ? $code . ' : ' : '') . $message : json_encode($error, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        $error = (string) $error;
        if (str_starts_with($error, '{') && ($json = json_decode($error, true))) {
            return self::flatten($json);
        }

        return trim(preg_replace('/\s+/', ' ', $error));
    }
}
