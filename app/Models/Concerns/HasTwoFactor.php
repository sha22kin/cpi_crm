<?php

namespace App\Models\Concerns;

use App\Support\Totp;
use Illuminate\Support\Str;

/** Two-step sign-in (authenticator app + recovery codes) for staff and student accounts. */
trait HasTwoFactor
{
    /** Is a code needed after the password? */
    public function needsTwoFactor(): bool
    {
        return config('crm.two_factor') && $this->two_factor_confirmed_at !== null;
    }

    /** @return string[] recovery codes, shown once */
    public function enableTwoFactor(string $secret, int $step): array
    {
        $codes = array_map(fn () => strtolower(Str::random(5).'-'.Str::random(5)), range(1, 8));
        $this->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_recovery' => array_map(fn ($c) => hash('sha256', $c), $codes),
            'two_factor_confirmed_at' => now(),
            'two_factor_last_step' => $step,
        ])->save();

        return $codes;
    }

    public function disableTwoFactor(): void
    {
        $this->forceFill(['two_factor_secret' => null, 'two_factor_recovery' => null, 'two_factor_confirmed_at' => null, 'two_factor_last_step' => 0])->save();
    }

    /** A code from the app, or one unused recovery code. Each works once. */
    public function passesTwoFactor(string $input): bool
    {
        $digits = Totp::digits($input);
        if (strlen($digits) === 6) {
            $step = Totp::verify((string) $this->two_factor_secret, $digits, (int) $this->two_factor_last_step);
            // Conditional update: two requests with the same code cannot both win.
            if ($step !== null && static::whereKey($this->id)->where('two_factor_last_step', '<', $step)->update(['two_factor_last_step' => $step])) {
                return true;
            }
        }
        $hash = hash('sha256', strtolower(trim($input)));
        $left = $this->two_factor_recovery ?? [];
        if (! in_array($hash, $left, true)) {
            return false;
        }
        $this->forceFill(['two_factor_recovery' => array_values(array_diff($left, [$hash]))])->save();

        return true;
    }
}
