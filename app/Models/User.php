<?php

namespace App\Models;

use App\Models\Concerns\HasTwoFactor;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;

/**
 * A login account. `cpi_user_id` links it to a record of the `roleUsers`
 * collection, which the portal's Users & Roles screen manages.
 */
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasTwoFactor, Notifiable;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'cpi_user_id',
        'name',
        'email',
        'role',
        'active',
        'status',
        'suspended_until',
        'password',
        'password_set_at',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_secret',
        'two_factor_recovery',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password_set_at' => 'datetime',
            'last_login_at' => 'datetime',
            'suspended_until' => 'datetime',
            'active' => 'boolean',
            'password' => 'hashed',
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery' => 'encrypted:array',
            'two_factor_confirmed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // A new password, or a suspension, also ends every "remember me on this device".
        static::saving(function (User $user) {
            if ($user->isDirty('password') || ($user->isDirty(['status', 'active']) && $user->effectiveStatus() !== 'active')) {
                $user->remember_token = Str::random(60);
            }
        });
    }

    /** Changes with the password: sessions signed in with an older one are refused. */
    public function sessionFingerprint(): string
    {
        return hash_hmac('sha256', (string) $this->getAuthPassword(), (string) config('app.key'));
    }

    public function isSuper(): bool
    {
        return $this->role === 'super';
    }

    public const STATUSES = ['active', 'suspended', 'blocked'];

    /** Current status; a suspension ends by itself after its last day. */
    public function effectiveStatus(): string
    {
        if (! $this->active) {
            return 'blocked';
        }
        $status = in_array($this->status, self::STATUSES, true) ? $this->status : 'active';
        if ($status === 'suspended' && $this->suspended_until && $this->suspended_until->isPast()) {
            return 'active';
        }

        return $status;
    }

    /** Can this account sign in at all? */
    public function canSignIn(): bool
    {
        return $this->active && $this->cpi_user_id && $this->password_set_at !== null
            && $this->effectiveStatus() === 'active';
    }
}
