<?php

namespace App\Support;

use App\Models\Organization;

/**
 * Modèles de SMS : un modèle par défaut est toujours proposé, la structure peut l'adapter et l'enregistrer.
 * Variables : {structure} {prenom} {nom} {evenement} {date} {heure} {lieu} {lien} {telephone} {mot_de_passe}
 */
class SmsTemplates
{
    public const TYPES = [
        'invitation' => [
            'label' => 'Invitation',
            'default' => '{structure} vous invite a {evenement} le {date} a {heure}. Repondez ici : {lien}',
        ],
        'reminder' => [
            'label' => 'Relance',
            'default' => 'Rappel : {structure} attend votre reponse pour {evenement} le {date}. Repondez ici : {lien}',
        ],
        'update' => [
            'label' => 'Mise à jour de l’événement',
            'default' => '{evenement} : information importante de {structure}. Details : {lien}',
        ],
        'thank_you' => [
            'label' => 'Remerciement',
            'default' => 'Merci {prenom} d\'avoir participe a {evenement}. A tres bientot ! {structure}',
        ],
        'scanner_access' => [
            'label' => 'Accès scanner',
            'default' => '{structure} : acces scanner {evenement}. Connexion : {lien} Tel : {telephone} Mot de passe : {mot_de_passe}',
        ],
    ];

    public static function default(string $type): string
    {
        return self::TYPES[$type]['default'] ?? '';
    }

    /** Modèle en vigueur pour la structure (le sien s'il l'a enregistré, sinon celui par défaut). */
    public static function for(?Organization $organization, string $type): string
    {
        $custom = (($organization?->settings ?? [])['sms_templates'] ?? [])[$type] ?? null;

        return is_string($custom) && trim($custom) !== '' ? $custom : self::default($type);
    }

    public static function isCustomized(?Organization $organization, string $type): bool
    {
        return self::for($organization, $type) !== self::default($type);
    }

    /** Enregistre le modèle de la structure ; null ou le texte par défaut = retour au modèle proposé. */
    public static function save(Organization $organization, string $type, ?string $template): void
    {
        $settings = $organization->settings ?? [];
        $templates = $settings['sms_templates'] ?? [];

        if ($template === null || trim($template) === '' || trim($template) === self::default($type)) {
            unset($templates[$type]);
        } else {
            $templates[$type] = trim($template);
        }

        $settings['sms_templates'] = $templates;
        $organization->update(['settings' => $settings]);
    }
}
