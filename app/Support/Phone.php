<?php

namespace App\Support;

class Phone
{
    /**
     * Normalisasi nomor Indonesia ke format internasional tanpa "+":
     * 0812-3456-789 / +62 812 3456 789 / 812345678 → 62812345678
     */
    public static function normalize(?string $raw): ?string
    {
        if ($raw === null) {
            return null;
        }

        $digits = preg_replace('/\D+/', '', $raw);

        if ($digits === '') {
            return null;
        }

        if (str_starts_with($digits, '0')) {
            $digits = '62'.substr($digits, 1);
        } elseif (str_starts_with($digits, '8')) {
            $digits = '62'.$digits;
        }

        return $digits;
    }

    /** Nomor HP Indonesia yang wajar: 62 8xx, total 10–15 digit. */
    public static function isValidIndonesianMobile(?string $normalized): bool
    {
        return $normalized !== null && (bool) preg_match('/^628\d{7,12}$/', $normalized);
    }

    /** 62812345678 → 0812-3456-78 (untuk tampilan) */
    public static function display(?string $normalized): string
    {
        if (! $normalized) {
            return '-';
        }

        $local = str_starts_with($normalized, '62') ? '0'.substr($normalized, 2) : $normalized;

        return trim(chunk_split($local, 4, '-'), '-');
    }
}
