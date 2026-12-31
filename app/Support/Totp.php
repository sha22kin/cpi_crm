<?php

namespace App\Support;

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

/** Time-based one-time codes (RFC 6238): six digits, 30 seconds, as used by authenticator apps. */
class Totp
{
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public static function secret(): string
    {
        $out = '';
        foreach (str_split(random_bytes(32)) as $byte) {
            $out .= self::ALPHABET[ord($byte) & 31];
        }

        return $out;
    }

    public static function code(string $secret, int $step): string
    {
        $bits = '';
        foreach (str_split($secret) as $char) {
            $bits .= str_pad(decbin((int) strpos(self::ALPHABET, $char)), 5, '0', STR_PAD_LEFT);
        }
        $key = implode('', array_map(fn ($b) => chr(bindec($b)), array_filter(str_split($bits, 8), fn ($b) => strlen($b) === 8)));
        $hash = hash_hmac('sha1', pack('J', $step), $key, true);
        $offset = ord($hash[19]) & 15;
        $number = unpack('N', substr($hash, $offset, 4))[1] & 0x7FFFFFFF;

        return str_pad((string) ($number % 1000000), 6, '0', STR_PAD_LEFT);
    }

    /** The time step a code belongs to (one step of clock drift allowed), or null. Steps up to $after are used up. */
    public static function verify(string $secret, string $code, int $after = 0): ?int
    {
        $now = intdiv(time(), 30);
        foreach ([$now, $now - 1, $now + 1] as $step) {
            if ($step > $after && hash_equals(self::code($secret, $step), $code)) {
                return $step;
            }
        }

        return null;
    }

    /** Bangla digits and spaces are fine. */
    public static function digits(mixed $code): string
    {
        $code = is_string($code) ? strtr($code, ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9']) : '';

        return preg_replace('/\D+/', '', $code);
    }

    /** QR picture for the authenticator app, as a data: address. */
    public static function qr(string $secret, string $email): string
    {
        $svg = (new Writer(new ImageRenderer(new RendererStyle(200, 2), new SvgImageBackEnd)))->writeString(self::uri($secret, $email));

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }

    public static function uri(string $secret, string $email): string
    {
        return 'otpauth://totp/'.rawurlencode('CPI Portal:'.$email).'?secret='.$secret.'&issuer='.rawurlencode('CPI Portal');
    }
}
