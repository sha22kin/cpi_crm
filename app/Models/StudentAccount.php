<?php

namespace App\Models;

use App\Models\Concerns\HasTwoFactor;
use App\Notifications\StudentResetPassword;
use Illuminate\Auth\Passwords\CanResetPassword;
use Illuminate\Contracts\Auth\CanResetPassword as CanResetPasswordContract;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * A student's login (guard `student`, /student-panel). `student_key` is the
 * record key of the student in the `students` collection; name and e-mail
 * are copied from that record by StudentRecords::syncAccounts().
 */
class StudentAccount extends Authenticatable implements CanResetPasswordContract
{
    use CanResetPassword, HasTwoFactor, Notifiable;

    public const STATUSES = ['active', 'suspended', 'blocked'];

    protected $fillable = ['student_key', 'email', 'name', 'password', 'created_by'];

    protected $hidden = ['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery'];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery' => 'encrypted:array',
            'two_factor_confirmed_at' => 'datetime',
            'password_set_at' => 'datetime',
            'suspended_until' => 'datetime',
            'last_login_at' => 'datetime',
        ];
    }

    /** Current status; a suspension ends by itself on its date. */
    public function effectiveStatus(): string
    {
        if ($this->status === 'suspended' && $this->suspended_until && $this->suspended_until->isPast()) {
            return 'active';
        }

        return in_array($this->status, self::STATUSES, true) ? $this->status : 'blocked';
    }

    public function canSignIn(): bool
    {
        return $this->email !== null && $this->password_set_at !== null && $this->effectiveStatus() === 'active';
    }

    /** May this account ask for a reset link? (No password yet is fine: that is how a student starts.) */
    public function canResetPassword(): bool
    {
        return $this->email !== null && $this->effectiveStatus() === 'active';
    }

    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new StudentResetPassword($token));
    }
}
