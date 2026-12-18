<?php

namespace App\Services;

use App\Models\ScheduledMessage;
use App\Models\SchoolEvent;
use Illuminate\Support\Collection;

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
     * Pesan gabungan untuk beberapa acara sejenis di tanggal yang sama (template sama, isian digabung).
     * Meta melarang baris baru di isian, jadi daftar ditulis satu baris:
     *  {{2}} "Open House KB-TK & Open House SD-2"
     *  {{3}} "Sabtu, 16 Januari 2027 · KB-TK pukul 09.00 WIB, SD-2 pukul 13.00 WIB"
     *  {{4}} "KB-TK: Gedung TK · SD-2: Gedung SD" (atau satu lokasi bila semuanya sama)
     *
     * @param  Collection<int, SchoolEvent>  $events
     * @return array<int, string>
     */
    public static function forEvents(ScheduledMessage $message, Collection $events): array
    {
        $events = $events->filter()->unique('id')->sortBy('starts_at')->values();
        $label = fn (SchoolEvent $e) => $e->level ?: $e->name;
        $schoolName = config('crm.school_name');

        $names = $events->pluck('name')->all();
        $last = array_pop($names);
        $title = $names ? implode(', ', $names).' & '.$last : $last;

        $first = $events->first()->starts_at;
        $schedule = $events->every(fn (SchoolEvent $e) => $e->starts_at->isSameDay($first))
            ? $first->locale('id')->translatedFormat('l, j F Y').' · '
                .$events->map(fn (SchoolEvent $e) => $label($e).' pukul '.$e->starts_at->format('H.i').' WIB')->implode(', ')
            : $events->map(fn (SchoolEvent $e) => $label($e).': '.$e->formattedSchedule())->implode('; ');

        $locations = $events->map(fn (SchoolEvent $e) => $e->location ?: $schoolName);
        $location = $locations->unique()->count() === 1
            ? $locations->first()
            : $events->map(fn (SchoolEvent $e) => $label($e).': '.($e->location ?: $schoolName))->implode(' · ');

        return array_map(self::oneLine(...), [$message->lead->parent_name, $title, $schedule, $location]);
    }

    /** Isian template WhatsApp tidak boleh berisi baris baru, tab, atau > 4 spasi berturut-turut. */
    private static function oneLine(string $text): string
    {
        return trim(preg_replace('/\s+/u', ' ', $text));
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
