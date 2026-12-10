<?php

if (! function_exists('format_wib')) {
    function format_wib(?string $utcDatetime, string $format = 'd/m/Y H:i'): string
    {
        if ($utcDatetime === null || trim($utcDatetime) === '') {
            return '—';
        }

        try {
            $dt = new DateTimeImmutable($utcDatetime, new DateTimeZone('UTC'));
            return $dt->setTimezone(new DateTimeZone('Asia/Jakarta'))->format($format) . ' WIB';
        } catch (Throwable) {
            return $utcDatetime;
        }
    }
}

if (! function_exists('format_id_number')) {
    function format_id_number(float|int|string $number, int $decimals = 0): string
    {
        return number_format((float) $number, $decimals, ',', '.');
    }
}

if (! function_exists('format_idr')) {
    function format_idr(float|int|string $amount, int $decimals = 0): string
    {
        $val    = (float) $amount;
        $prefix = $val < 0 ? '-Rp ' : 'Rp ';

        return $prefix . number_format(abs($val), $decimals, ',', '.');
    }
}
