<?php

namespace App\Support;

use DateTimeInterface;
use Illuminate\Support\Carbon;

final class Format
{
    /** HH:MM:SS.mmm; $sep koma dipakai SRT. */
    public static function time(float|string|null $seconds, string $sep = '.'): string
    {
        if ($seconds === null) {
            return '-';
        }
        $ms = (int) round(max(0, (float) $seconds) * 1000);

        return sprintf('%02d:%02d:%02d%s%03d', intdiv($ms, 3600000), intdiv($ms, 60000) % 60, intdiv($ms, 1000) % 60, $sep, $ms % 1000);
    }

    public static function bytes(int|string|null $bytes): string
    {
        $b = (float) $bytes;
        foreach (['B', 'KB', 'MB', 'GB'] as $unit) {
            if ($b < 1024) {
                break;
            }
            $b /= 1024;
        }

        return number_format($b, $unit === 'B' ? 0 : 1, ',', '.').' '.$unit;
    }

    public static function date(DateTimeInterface|string|null $d, bool $time = true): string
    {
        return $d ? Carbon::parse($d)->locale('id')->translatedFormat($time ? 'j F Y, H:i' : 'j F Y') : '-';
    }

    public static function number(float|string|null $n, int $dec = 2): string
    {
        return $n === null ? '-' : number_format((float) $n, $dec, ',', '.');
    }

    /** Nilai bebas (array, bool, null) menjadi teks yang terbaca. */
    public static function value(mixed $v): string
    {
        return match (true) {
            $v === null || $v === '' || $v === [] => '-',
            is_bool($v) => $v ? 'ya' : 'tidak',
            is_array($v) => array_is_list($v) ? implode('; ', array_map(self::value(...), $v)) : implode(', ', array_map(fn ($k, $x) => "$k: ".self::value($x), array_keys($v), $v)),
            is_float($v) => rtrim(rtrim(number_format($v, 4, ',', ''), '0'), ','),
            default => (string) $v,
        };
    }
}
