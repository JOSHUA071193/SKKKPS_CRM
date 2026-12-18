<?php

namespace App\Services;

use App\Models\ScheduledMessage;

/**
 * Nilai {{1}}, {{2}}, ... untuk setiap template.
 * Urutan di sini HARUS sama dengan urutan variabel di template yang disetujui Meta.
 */
class TemplateParameters
{
    /** @return array<int, string> */
    public static function for(ScheduledMessage $message): array
    {
        $lead = $message->lead;
        $event = $message->event;
        $name = $lead->parent_name;

        return match ($message->template_key) {
            'thank_you' => [$name],
            'school_intro' => [$name, $lead->levelsLabel()],
            'event_invite', 'reminder_h7', 'reminder_h1' => [
                $name,
                $event->name,
                $event->formattedSchedule(),
                $event->location ?: config('crm.school_name'),
            ],
            'post_event' => [$name, $event->name],
            default => [$name],
        };
    }

    /**
     * Nilai contoh untuk tes kirim. Jumlah & urutannya harus sama dengan for().
     *
     * @return array<int, string>
     */
    public static function sample(string $key): array
    {
        return match ($key) {
            'school_intro' => ['Budi (tes)', 'SD-1'],
            'event_invite', 'reminder_h7', 'reminder_h1' => [
                'Budi (tes)',
                'Open House (tes)',
                now()->addWeek()->locale('id')->translatedFormat('l, j F Y').' pukul 09.00 WIB',
                config('crm.school_name'),
            ],
            'post_event' => ['Budi (tes)', 'Open House (tes)'],
            default => ['Budi (tes)'],
        };
    }

    /** Keterangan variabel untuk ditampilkan di admin. */
    public static function hint(string $key): string
    {
        return match ($key) {
            'thank_you' => '{{1}} nama orang tua',
            'school_intro' => '{{1}} nama orang tua, {{2}} jenjang',
            'event_invite', 'reminder_h7', 'reminder_h1' => '{{1}} nama orang tua, {{2}} nama acara, {{3}} hari/tanggal/jam, {{4}} lokasi',
            'post_event' => '{{1}} nama orang tua, {{2}} nama acara',
            default => '{{1}} nama orang tua',
        };
    }
}
