<?php

namespace App\Filament\Resources\SchoolEvents\Pages\Concerns;

use App\Models\SchoolEvent;
use Filament\Notifications\Notification;

/**
 * Setelah acara disimpan: ingatkan bila sudah ada acara sejenis untuk JENJANG yang sama
 * di hari yang sama (dan tahun ajaran yang sama) → kemungkinan acara terinput dua kali,
 * sehingga orang tua menerima undangan ganda. Hanya peringatan; acara tetap tersimpan.
 */
trait WarnsAboutSimilarEvents
{
    protected function warnAboutSimilarEvents(SchoolEvent $event): void
    {
        $duplicates = SchoolEvent::query()
            ->whereKeyNot($event->getKey())
            ->where('type', $event->type)
            ->whereDate('starts_at', $event->starts_at->toDateString())
            ->when(
                $event->level,
                fn ($q) => $q->where('level', $event->level),
                fn ($q) => $q->whereNull('level'),
            )
            ->when($event->school_year, fn ($q) => $q->where(fn ($q) => $q
                ->whereNull('school_year')
                ->orWhere('school_year', $event->school_year)))
            ->orderBy('starts_at')
            ->get();

        if ($duplicates->isEmpty()) {
            return;
        }

        $level = $event->level ?: 'semua jenjang';

        Notification::make()
            ->warning()
            ->title("Sudah ada {$event->typeLabel()} {$level} di hari yang sama")
            ->body('Acara: '.$duplicates
                ->map(fn (SchoolEvent $e) => $e->name.' ('.$e->starts_at->format('H:i').($e->location ? ', '.$e->location : '').')')
                ->implode('; ')
                .'. Bila ini acara yang sama, hapus salah satunya supaya orang tua tidak menerima undangan ganda.')
            ->persistent()
            ->send();
    }
}
