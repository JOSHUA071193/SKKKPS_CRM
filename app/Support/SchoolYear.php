<?php

namespace App\Support;

class SchoolYear
{
    /**
     * Pilihan tahun ajaran untuk formulir, mis. ['2027-2028' => '2027-2028', '2028-2029' => '2028-2029'].
     *
     * @return array<string, string>
     */
    public static function options(): array
    {
        $cfg = config('crm.school_years');

        if (filled($cfg['manual'])) {
            $years = array_values(array_filter(array_map('trim', explode(',', $cfg['manual']))));

            return array_combine($years, $years);
        }

        $now = now();
        // Tahun ajaran yang sedang berjalan dimulai pada tahun ini (jika sudah lewat bulan mulai) atau tahun lalu.
        $currentStart = $now->month >= $cfg['start_month'] ? $now->year : $now->year - 1;

        $options = [];
        for ($i = 1; $i <= $cfg['count']; $i++) {
            $label = ($currentStart + $i).'-'.($currentStart + $i + 1);
            $options[$label] = $label;
        }

        return $options;
    }
}
