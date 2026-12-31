<?php

namespace App\Support;

use Closure;
use Illuminate\Validation\Rules\Password;

/** One password rule for staff and students: 8+ characters, letters and digits, not an obvious one. */
class PasswordRules
{
    private const OBVIOUS = ['password', 'passw0rd', 'admin', 'qwerty', 'asdf', 'abcd', 'abc123', 'student', 'teacher', 'cpi', 'bangladesh', 'iloveyou', 'welcome'];

    /** @return array<int, mixed> */
    public static function rules(): array
    {
        return ['required', 'string', 'max:200', Password::min(8)->letters()->numbers(), function (string $attribute, mixed $value, Closure $fail) {
            // "password123", "Admin@2026": an obvious word with only digits and signs around it.
            $core = preg_replace('/[^a-z]+/', '', strtolower((string) $value));
            if (in_array($core, array_map(fn ($w) => preg_replace('/[^a-z]+/', '', $w), self::OBVIOUS), true)) {
                $fail('The password is too easy to guess.');
            }
        }];
    }
}
