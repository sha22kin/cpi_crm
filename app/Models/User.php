<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * A login account. `cpi_user_id` links it to a record of the `roleUsers`
 * collection, which the portal's Users & Roles screen manages.
 */
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'cpi_user_id',
        'name',
        'email',
        'role',
        'active',
        'password',
        'password_set_at',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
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
            'active' => 'boolean',
            'password' => 'hashed',
        ];
    }

    public function isSuper(): bool
    {
        return $this->role === 'super';
    }

    /** Can this account sign in at all? */
    public function canSignIn(): bool
    {
        return $this->active && $this->cpi_user_id && $this->password_set_at !== null;
    }
}
