<?php

namespace App\Support;

use stdClass;

/**
 * Phone and NID numbers are stored encrypted inside the record JSON
 * (config crm.sealed), so a leaked database alone does not reveal them.
 *
 * seal() just before a write, open() right after a read; everything in between
 * works with the plain record. The key comes from APP_KEY: without it the
 * numbers cannot be read back (encrypted backups carry it).
 */
class Sealed
{
    private const PREFIX = 'enc:v1:';

    private const JSON = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_LINE_TERMINATORS | JSON_THROW_ON_ERROR;

    public static function seal(string $collection, string $json): string
    {
        $paths = config("crm.sealed.$collection");
        if (! $paths) {
            return $json;
        }
        $record = json_decode($json);
        if (! $record instanceof stdClass) {
            return $json;
        }
        $changed = false;
        foreach ($paths as $path) {
            [$parent, $field] = str_contains($path, '.') ? explode('.', $path, 2) : [null, $path];
            $at = $parent === null ? $record : ($record->{$parent} ?? null);
            $value = $at instanceof stdClass ? ($at->{$field} ?? null) : null;
            if (is_string($value) && $value !== '' && ! str_starts_with($value, self::PREFIX)) {
                $at->{$field} = self::encrypt($value);
                $changed = true;
            }
        }

        return $changed ? json_encode($record, self::JSON) : $json;
    }

    /** Works on the raw JSON, so the rest of the record stays byte for byte the same. */
    public static function open(?string $json): ?string
    {
        if ($json === null || ! str_contains($json, self::PREFIX)) {
            return $json;
        }

        return preg_replace_callback('/"'.self::PREFIX.'([A-Za-z0-9_-]+)"/', function ($m) {
            $plain = self::decrypt($m[1]);

            return $plain === null ? $m[0] : json_encode($plain, self::JSON);
        }, $json);
    }

    /** Same number, same value: lets the duplicate check work without storing the number. */
    public static function blind(string $value): string
    {
        return 'h:'.hash_hmac('sha256', $value, self::key('blind'));
    }

    /** For the activity log: only the last three characters. */
    public static function mask(string $collection, mixed $record): mixed
    {
        if (! is_array($record)) {
            return $record;
        }
        foreach (config("crm.sealed.$collection", []) as $path) {
            $value = data_get($record, $path);
            if (is_string($value) && $value !== '') {
                data_set($record, $path, '•••'.mb_substr($value, -3));
            }
        }

        return $record;
    }

    private static function key(string $use): string
    {
        $key = (string) config('app.key');
        $key = str_starts_with($key, 'base64:') ? base64_decode(substr($key, 7)) : $key;

        return hash_hkdf('sha256', $key, 32, 'cpi-sealed-'.$use);
    }

    private static function encrypt(string $plain): string
    {
        $iv = random_bytes(12);
        $cipher = openssl_encrypt($plain, 'aes-256-gcm', self::key('data'), OPENSSL_RAW_DATA, $iv, $tag);

        return self::PREFIX.rtrim(strtr(base64_encode($iv.$tag.$cipher), '+/', '-_'), '=');
    }

    private static function decrypt(string $value): ?string
    {
        $raw = base64_decode(strtr($value, '-_', '+/'), true);
        if ($raw === false || strlen($raw) < 29) {
            return null;
        }
        $plain = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', self::key('data'), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));

        return $plain === false ? null : $plain;
    }
}
