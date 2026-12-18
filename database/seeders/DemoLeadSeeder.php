<?php

namespace Database\Seeders;

use App\Models\Lead;
use App\Support\SchoolYear;
use Illuminate\Database\Seeder;

/**
 * Data contoh untuk mencoba dashboard. HANYA untuk lokal:
 *   php artisan db:seed --class=DemoLeadSeeder
 * Hapus lagi dengan: php artisan migrate:fresh --seed
 */
class DemoLeadSeeder extends Seeder
{
    public function run(): void
    {
        $names = ['Budi Santoso', 'Maria Siregar', 'Yohanes Simanjuntak', 'Ruth Damanik', 'Daniel Sinaga',
            'Grace Purba', 'Samuel Manurung', 'Lidia Saragih', 'Paulus Tambunan', 'Ester Nainggolan',
            'Andreas Sitorus', 'Debora Hutapea', 'Markus Panjaitan', 'Sarah Lumbantobing', 'Timotius Gultom'];
        $schools = ['-', 'TK Methodist', 'SD Negeri 1', 'SD Swasta Kartika', 'SMP Negeri 2', 'SMP Cinta Rakyat'];
        $heard = array_diff(array_keys(config('crm.heard_from_options')), ['lainnya']);
        $levels = array_keys(config('crm.levels'));
        $years = array_keys(SchoolYear::options());
        $sources = ['kkcup', 'kkcup', 'kkcup', 'instagram', 'instagram', 'facebook', 'website', 'teman', 'gereja'];
        $statuses = ['baru', 'baru', 'baru', 'dihubungi', 'dihubungi', 'tertarik', 'hadir_acara', 'konsultasi', 'daftar_pmb', 'diterima', 'tidak_berminat'];

        for ($i = 0; $i < 120; $i++) {
            $created = now()->subDays(random_int(0, 60))->setTime(random_int(7, 21), random_int(0, 59));

            $lead = Lead::create([
                'parent_name' => $names[array_rand($names)],
                'whatsapp' => '628'.random_int(1100000000, 5999999999),
                'levels' => (array) array_rand(array_flip($levels), random_int(1, 2)),
                'school_year' => $years[array_rand($years)],
                'interest_open_house' => (bool) random_int(0, 1),
                'interest_kk_fair' => (bool) random_int(0, 1),
                'source' => $sources[array_rand($sources)],
                'heard_from' => (array) array_rand(array_flip($heard), random_int(1, 3)),
                'current_school' => $schools[array_rand($schools)],
                'consent_whatsapp' => true,
                'consent_at' => $created,
                'privacy_accepted_at' => $created,
                'status' => $statuses[array_rand($statuses)],
            ]);

            $lead->forceFill(['created_at' => $created, 'updated_at' => $created])->save();
        }
    }
}
