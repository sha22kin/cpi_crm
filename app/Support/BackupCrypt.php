<?php

namespace App\Support;

use RuntimeException;

/**
 * Password-encrypted backup files, readable without this program too:
 *   openssl enc -d -aes-256-cbc -pbkdf2 -iter 600000 -md sha256 -in FILE.enc -out FILE
 */
class BackupCrypt
{
    private const ITERATIONS = 600000;

    private const CHUNK = 1048576;

    public static function encrypt(string $from, string $to, string $password): void
    {
        $salt = random_bytes(8);
        self::run($from, $to, 'Salted__'.$salt, 0, $password, $salt, true);
    }

    public static function decrypt(string $from, string $to, string $password): void
    {
        $head = (string) file_get_contents($from, false, null, 0, 16);
        if (strlen($head) !== 16 || ! str_starts_with($head, 'Salted__')) {
            throw new RuntimeException('Not an encrypted backup file.');
        }
        self::run($from, $to, '', 16, $password, substr($head, 8), false);
    }

    private static function run(string $from, string $to, string $prefix, int $skip, string $password, string $salt, bool $encrypt): void
    {
        $in = fopen($from, 'rb');
        $out = fopen($to, 'wb');
        if (! $in || ! $out) {
            throw new RuntimeException("Cannot open $from or $to");
        }
        [$key, $iv] = str_split(hash_pbkdf2('sha256', $password, $salt, self::ITERATIONS, 48, true), 32);
        fseek($in, $skip);
        $left = filesize($from) - $skip;
        fwrite($out, $prefix);
        do {
            $data = $left > 0 ? (string) stream_get_contents($in, min($left, self::CHUNK)) : '';
            $left -= strlen($data);
            $last = $left <= 0;
            $flags = OPENSSL_RAW_DATA | ($last ? 0 : OPENSSL_ZERO_PADDING);
            $done = $encrypt ? openssl_encrypt($data, 'aes-256-cbc', $key, $flags, $iv) : openssl_decrypt($data, 'aes-256-cbc', $key, $flags, $iv);
            if ($done === false || ($data === '' && ! $last) || fwrite($out, $done) !== strlen($done)) {
                fclose($in);
                fclose($out);
                @unlink($to);
                throw new RuntimeException('Wrong backup password or damaged file.');
            }
            $iv = substr($encrypt ? $done : $data, -16);
        } while (! $last);
        fclose($in);
        fclose($out);
    }
}
