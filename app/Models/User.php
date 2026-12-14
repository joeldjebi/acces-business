<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'organization_id',
        'phone',
        'must_change_password',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_platform_owner' => 'boolean',
        ];
    }

    /** Champs du super administrateur de la plateforme qui ne peuvent jamais changer. */
    public const OWNER_LOCKED = ['name', 'email', 'role', 'organization_id', 'is_platform_owner', 'phone'];

    protected static function booted(): void
    {
        // Le super administrateur de la plateforme ne peut être ni supprimé, ni modifié (identité, rôle).
        // Seuls son mot de passe et son jeton « se souvenir de moi » peuvent évoluer.
        static::deleting(function (User $user) {
            if ($user->getOriginal('is_platform_owner')) {
                throw new \RuntimeException('Le super administrateur de la plateforme ne peut pas être supprimé.');
            }
        });

        static::updating(function (User $user) {
            if ($user->getOriginal('is_platform_owner') && $user->isDirty(self::OWNER_LOCKED)) {
                throw new \RuntimeException('Le super administrateur de la plateforme ne peut pas être modifié.');
            }
        });

        // Il n'y a qu'un seul super administrateur : le statut ne se donne pas à la création d'un compte.
        static::creating(function (User $user) {
            $user->is_platform_owner = false;
        });
    }

    /** Super administrateur de la plateforme (unique, protégé). */
    public function isPlatformOwner(): bool
    {
        return $this->isPlatformAdmin() && (bool) $this->is_platform_owner;
    }

    /**
     * Vérifie si l'utilisateur administre la plateforme
     */
    public function isPlatformAdmin(): bool
    {
        return $this->role === 'platform_admin';
    }

    /**
     * Vérifie si l'utilisateur est super admin
     */
    public function isSuperAdmin(): bool
    {
        return $this->role === 'super_admin';
    }

    /**
     * Vérifie si l'utilisateur est admin
     */
    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    /**
     * Vérifie si l'utilisateur est manager
     */
    public function isManager(): bool
    {
        return $this->role === 'manager';
    }

    /**
     * Vérifie si l'utilisateur est modérateur
     */
    public function isModerateur(): bool
    {
        return $this->role === 'moderateur';
    }

    /**
     * Vérifie si l'utilisateur peut créer des utilisateurs
     */
    public function canCreateUsers(): bool
    {
        return $this->isSuperAdmin() || $this->isPlatformAdmin();
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(Event::class);
    }

    /** Agent d'accueil : scanne les invitations des événements qui lui sont attribués. */
    public function isScanner(): bool
    {
        return $this->role === 'scanner';
    }

    /** Événements sur lesquels ce scanner est autorisé. */
    public function scannerEvents(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(Event::class, 'event_scanner')->withTimestamps();
    }
}
