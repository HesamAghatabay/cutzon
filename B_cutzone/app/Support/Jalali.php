<?php

namespace App\Support;

/**
 * Minimal Gregorian to Jalali (Persian) conversion for display only. Dates are stored as Gregorian.
 */
class Jalali
{
    public const MONTHS = [
        'فروردین', 'اردیبهشت', 'خرداد', 'تیر', 'مرداد', 'شهریور',
        'مهر', 'آبان', 'آذر', 'دی', 'بهمن', 'اسفند',
    ];

    /** Index 0 is Sunday (same as PHP "w"). */
    public const WEEKDAYS = ['یکشنبه', 'دوشنبه', 'سه‌شنبه', 'چهارشنبه', 'پنجشنبه', 'جمعه', 'شنبه'];

    /**
     * @return array{0: int, 1: int, 2: int} [year, month, day]
     */
    public static function convert(int $gy, int $gm, int $gd): array
    {
        $offsets = [0, 31, 59, 90, 120, 151, 181, 212, 243, 273, 304, 334];
        $gy2 = $gm > 2 ? $gy + 1 : $gy;

        $days = 355666 + (365 * $gy) + intdiv($gy2 + 3, 4) - intdiv($gy2 + 99, 100) + intdiv($gy2 + 399, 400) + $gd + $offsets[$gm - 1];

        $jy = -1595 + (33 * intdiv($days, 12053));
        $days %= 12053;
        $jy += 4 * intdiv($days, 1461);
        $days %= 1461;

        if ($days > 365) {
            $jy += intdiv($days - 1, 365);
            $days = ($days - 1) % 365;
        }

        if ($days < 186) {
            $jm = 1 + intdiv($days, 31);
            $jd = 1 + ($days % 31);
        } else {
            $jm = 7 + intdiv($days - 186, 30);
            $jd = 1 + (($days - 186) % 30);
        }

        return [$jy, $jm, $jd];
    }

    /**
     * @return array{0: int, 1: int, 2: int}
     */
    public static function fromDate(string $date): array
    {
        [$y, $m, $d] = array_map('intval', explode('-', substr($date, 0, 10)));

        return self::convert($y, $m, $d);
    }

    /** Example: ۱۹ آذر */
    public static function dayMonth(string $date): string
    {
        [, $month, $day] = self::fromDate($date);

        return self::digits($day).' '.self::MONTHS[$month - 1];
    }

    /** Example: ۱۴۰۵/۹/۱۹ */
    public static function full(string $date): string
    {
        [$year, $month, $day] = self::fromDate($date);

        return self::digits($year.'/'.$month.'/'.$day);
    }

    public static function weekday(string $date): string
    {
        return self::WEEKDAYS[(int) (new \DateTimeImmutable($date))->format('w')];
    }

    public static function digits(string|int $value): string
    {
        return strtr((string) $value, [
            '0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴',
            '5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹',
        ]);
    }
}
