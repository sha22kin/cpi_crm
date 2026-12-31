<?php

namespace App\Support;

use Illuminate\Support\HtmlString;

/**
 * Bangla + English output for server-rendered pages: both are printed and
 * the page's language switch shows one (same as the sign-in pages).
 */
class Bi
{
    private const DIGITS = ['0' => '০', '1' => '১', '2' => '২', '3' => '৩', '4' => '৪', '5' => '৫', '6' => '৬', '7' => '৭', '8' => '৮', '9' => '৯'];

    private const MONTHS_BN = ['জানুয়ারি', 'ফেব্রুয়ারি', 'মার্চ', 'এপ্রিল', 'মে', 'জুন', 'জুলাই', 'আগস্ট', 'সেপ্টেম্বর', 'অক্টোবর', 'নভেম্বর', 'ডিসেম্বর'];

    private const MONTHS_EN = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];

    public const TECH_EN = ['Civil Technology', 'Electrical Technology', 'Computer Technology', 'Mechanical Technology', 'Mechatronics Technology', 'Automobile Technology', 'Garments Design & Pattern Making'];

    public const TECH_BN = ['সিভিল', 'ইলেকট্রিক্যাল', 'কম্পিউটার', 'মেকানিক্যাল', 'মেকাট্রনিক্স', 'অটোমোবাইল', 'গার্মেন্টস ডিজাইন'];

    public const FEES = [
        'Monthly Tuition' => 'মাসিক বেতন', 'Semester Fee' => 'সেমিস্টার ফি', 'Exam Form Fill-up' => 'পরীক্ষার ফরম ফিলাপ',
        'Admission Fee' => 'ভর্তি ফি', 'Re-Admission Fee' => 'পুনঃভর্তি ফি', 'Lab Fee' => 'ল্যাব ফি', 'Other Fee' => 'অন্যান্য ফি',
    ];

    private const ORD = [1 => '১ম', 2 => '২য়', 3 => '৩য়', 4 => '৪র্থ', 5 => '৫ম', 6 => '৬ষ্ঠ', 7 => '৭ম', 8 => '৮ম'];

    public static function text(string $bn, string $en): HtmlString
    {
        return new HtmlString('<span data-lang-bn>'.e($bn).'</span><span data-lang-en>'.e($en).'</span>');
    }

    public static function digits(string $s): string
    {
        return strtr($s, self::DIGITS);
    }

    public static function num(float|int|string $n, int $decimals = 0): HtmlString
    {
        $en = is_numeric($n) ? number_format((float) $n, $decimals) : (string) $n;

        return self::text(self::digits($en), $en);
    }

    public static function money(float|int $n): HtmlString
    {
        $en = number_format($n, fmod($n, 1) ? 2 : 0);

        return self::text('৳ '.self::digits($en), 'Tk '.$en);
    }

    public static function date(?string $d): HtmlString
    {
        if (! $d || ! preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $d, $m)) {
            return self::text('—', '—');
        }
        $month = (int) $m[2] - 1;

        return self::text(self::digits((int) $m[3].' ').(self::MONTHS_BN[$month] ?? '').' '.self::digits($m[1]), (int) $m[3].' '.(self::MONTHS_EN[$month] ?? '').' '.$m[1]);
    }

    /** "2026-12" → December 2026 */
    public static function period(?string $p): HtmlString
    {
        if (! $p || ! preg_match('/^(\d{4})-(\d{2})$/', $p, $m)) {
            return self::text($p ?: '—', $p ?: '—');
        }
        $month = (int) $m[2] - 1;

        return self::text((self::MONTHS_BN[$month] ?? '').' '.self::digits($m[1]), (self::MONTHS_EN[$month] ?? '').' '.$m[1]);
    }

    public static function tech(mixed $t): HtmlString
    {
        $i = (int) $t;

        return self::text(self::TECH_BN[$i] ?? (string) $t, self::TECH_EN[$i] ?? (string) $t);
    }

    public static function semester(mixed $s): HtmlString
    {
        $n = (int) $s;

        return self::text((self::ORD[$n] ?? self::digits((string) $n)).' সেমিস্টার', 'Semester '.$n);
    }

    public static function fee(string $type): HtmlString
    {
        return self::text(self::FEES[$type] ?? $type, $type);
    }
}
