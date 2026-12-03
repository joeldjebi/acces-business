<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class EventAccessLink extends Model
{
    use BelongsToOrganization;

    protected $fillable = [
        'organization_id',
        'event_id',
        'email_destinataire',
        'nom',
        'prenom',
        'telephone',
        'entreprise',
        'fonction',
        'token_unique',
        'short_code',
        'sms_status',
        'sms_sent_at',
        'sms_ticket',
        'envoye_par',
        'envoye_le',
        'utilise_le',
        'est_utilise',
        'last_reminder_sent_at',
        'reminder_count',
    ];

    protected $casts = [
        'est_utilise' => 'boolean',
        'envoye_le' => 'datetime',
        'utilise_le' => 'datetime',
        'sms_sent_at' => 'datetime',
        'last_reminder_sent_at' => 'datetime',
    ];

    /**
     * Boot du modèle pour générer automatiquement le token
     */
    protected static function boot()
    {
        parent::boot();

        static::creating(function ($link) {
            if (empty($link->token_unique)) {
                $link->token_unique = Str::random(32);
            }
            if (empty($link->short_code)) {
                do {
                    $code = Str::random(8);
                } while (static::where('short_code', $code)->exists());
                $link->short_code = $code;
            }
            if (empty($link->envoye_le)) {
                $link->envoye_le = now();
            }
        });
    }

    /**
     * Relation avec l'événement
     */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /**
     * Relation avec l'utilisateur qui a envoyé le lien
     */
    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'envoye_par');
    }

    /**
     * Marque le lien comme utilisé
     */
    public function markAsUsed(): void
    {
        $this->update([
            'est_utilise' => true,
            'utilise_le' => now(),
        ]);
    }

    /**
     * Vérifie si le lien est valide (non utilisé)
     */
    public function isValid(): bool
    {
        return !$this->est_utilise;
    }

    /**
     * Génère l'URL complète du lien d'accès
     */
    public function getAccessUrlAttribute(): string
    {
        return route('events.access', [
            'event' => $this->event_id,
            'token' => $this->token_unique,
        ]);
    }

    /**
     * Lien court pour les SMS (redirige vers le lien d'accès complet).
     */
    public function getShortUrlAttribute(): string
    {
        return $this->short_code ? route('invitation.short', $this->short_code) : $this->access_url;
    }
}
