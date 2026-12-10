<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;

class User extends Authenticatable
{
    protected $fillable = ['email', 'name', 'phone', 'tax_id', 'address', 'role', 'last_login_at',
        'stripe_customer_id', 'stripe_pm_id', 'card_brand', 'card_last4', 'card_exp', 'welcomed_at'];

    protected $hidden = ['remember_token', 'login_link_hash'];

    public const ROLES = ['member' => 'Familia / alumno', 'monitor' => 'Monitor', 'admin' => 'Administrador'];

    protected function casts(): array
    {
        return ['last_login_at' => 'datetime', 'terms_accepted_at' => 'datetime', 'login_link_expires_at' => 'datetime', 'welcomed_at' => 'datetime'];
    }

    public function students(): HasMany
    {
        return $this->hasMany(Student::class, 'guardian_id')->orderBy('first_name');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->latest('id');
    }

    public function classGroups(): HasMany
    {
        return $this->hasMany(ClassGroup::class, 'monitor_id');
    }

    /** Los emails de ADMIN_EMAILS son siempre administradores, aunque su rol guardado sea otro. */
    public function isAdmin(): bool
    {
        return $this->role === 'admin' || $this->isSuperAdmin() || in_array($this->email, config('school.admins'), true);
    }

    /** El superadmin (SUPERADMIN_EMAIL) configura la plataforma y no se le pueden quitar permisos. */
    public function isSuperAdmin(): bool
    {
        return config('school.superadmin') !== '' && $this->email === config('school.superadmin');
    }

    public function passkeys(): HasMany
    {
        return $this->hasMany(Passkey::class)->latest('id');
    }

    public function roleLabel(): string
    {
        return $this->isSuperAdmin() ? 'Superadmin' : (self::ROLES[$this->isAdmin() ? 'admin' : $this->role] ?? $this->role);
    }

    public function isMonitor(): bool
    {
        return $this->isAdmin() || $this->role === 'monitor';
    }

    /** Equipo (monitor o administrador): no se puede «ver como» ni enviarle enlaces desde la ficha. */
    public function isStaff(): bool
    {
        return $this->isMonitor();
    }

    public function hasCard(): bool
    {
        return (bool) $this->stripe_pm_id;
    }

    public function cardLabel(): string
    {
        return $this->card_last4 ? ucfirst((string) $this->card_brand).' ·· '.$this->card_last4 : 'Sin tarjeta';
    }

    public function displayName(): string
    {
        return $this->name ?: $this->email;
    }

    public static function normalizeEmail(string $email): string
    {
        return mb_strtolower(trim($email));
    }

    /** Busca o crea al usuario de un email ya verificado. */
    public static function forVerifiedEmail(string $email, ?string $name = null): self
    {
        $user = static::firstOrNew(['email' => static::normalizeEmail($email)]);
        if (! $user->name && $name) {
            $user->name = mb_substr(trim($name), 0, 120);
        }
        $user->save();

        return $user;
    }
}
