<?php

namespace App\Filament\Resources\SchoolEvents\Tables;

use App\Models\SchoolEvent;
use App\Services\NurtureScheduler;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Collection;

class SchoolEventsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('starts_at', 'desc')
            ->modifyQueryUsing(fn ($query) => $query
                ->withCount([
                    'invitations',
                    'invitations as attended_count' => fn ($q) => $q->where('status', 'hadir'),
                ]))
            ->columns([
                TextColumn::make('name')
                    ->label('Acara')
                    ->description(fn (SchoolEvent $record) => $record->location)
                    ->searchable(),
                TextColumn::make('type')
                    ->label('Jenis')
                    ->formatStateUsing(fn (string $state) => config('crm.event_types')[$state] ?? $state)
                    ->badge(),
                TextColumn::make('school_year')
                    ->label('Tahun ajaran')
                    ->placeholder('Semua')
                    ->sortable(),
                TextColumn::make('level')
                    ->label('Jenjang')
                    ->badge()
                    ->placeholder('Semua'),
                TextColumn::make('starts_at')
                    ->label('Jadwal')
                    ->dateTime('D, d M Y H:i')
                    ->sortable(),
                TextColumn::make('invitations_count')
                    ->label('Diundang')
                    ->numeric(),
                TextColumn::make('attended_count')
                    ->label('Hadir')
                    ->numeric(),
                TextColumn::make('invitations_sent_at')
                    ->label('Undangan dikirim')
                    ->since()
                    ->placeholder('Belum'),
            ])
            ->recordActions([
                Action::make('invite')
                    ->label('Kirim undangan')
                    ->icon(Heroicon::OutlinedPaperAirplane)
                    ->color('primary')
                    ->visible(fn (SchoolEvent $record) => $record->starts_at->isFuture())
                    ->requiresConfirmation()
                    ->modalHeading('Kirim undangan WhatsApp')
                    ->modalDescription(fn (SchoolEvent $record) => static::inviteSummary(collect([$record])).' Lanjutkan?')
                    ->modalSubmitActionLabel('Ya, kirim undangan')
                    ->action(fn (SchoolEvent $record) => static::invite(collect([$record]))),
                EditAction::make(),
            ])
            ->toolbarActions([
                // Centang beberapa acara (mis. Open House KB-TK & SD-2 di hari yang sama) lalu kirim sekaligus:
                // orang tua yang cocok dengan beberapa acara di tanggal yang sama menerima satu pesan gabungan.
                BulkAction::make('inviteSelected')
                    ->label('Kirim undangan')
                    ->icon(Heroicon::OutlinedPaperAirplane)
                    ->color('primary')
                    ->requiresConfirmation()
                    ->modalHeading('Kirim undangan untuk acara terpilih')
                    ->modalDescription(fn (Collection $records) => static::inviteSummary(static::upcoming($records)).' Lanjutkan?')
                    ->modalSubmitActionLabel('Ya, kirim undangan')
                    ->action(fn (Collection $records) => static::invite(static::upcoming($records)))
                    ->deselectRecordsAfterCompletion(),
            ]);
    }

    /** Hanya acara yang belum lewat yang bisa diundang. */
    protected static function upcoming(Collection $events): Collection
    {
        return $events->filter(fn (SchoolEvent $e) => $e->starts_at->isFuture())->values();
    }

    /**
     * Ringkasan sebelum mengirim: jumlah lead per acara + berapa orang tua yang pesannya
     * digabung karena cocok dengan beberapa acara sejenis di tanggal yang sama.
     */
    protected static function inviteSummary(Collection $events): string
    {
        if ($events->isEmpty()) {
            return 'Tidak ada acara yang akan datang di pilihan ini.';
        }

        $scheduler = app(NurtureScheduler::class);
        $lines = [];
        $slots = []; // lead_id => ["open_house|2027-01-16" => jumlah acara]

        foreach ($events as $event) {
            $ids = $scheduler->eligibleLeadsQuery($event)->pluck('id');
            $lines[] = "{$event->name}: {$ids->count()} lead";
            $slot = $event->type.'|'.$event->starts_at->toDateString();

            foreach ($ids as $id) {
                $slots[$id][$slot] = ($slots[$id][$slot] ?? 0) + 1;
            }

            // Undangan acara sejenis di tanggal yang sama yang sudah ada (dikirim sebelumnya).
            $alreadyInvited = SchoolEvent::query()
                ->whereKeyNot($event->getKey())
                ->whereNotIn('id', $events->map(fn (SchoolEvent $e) => $e->getKey())->all())
                ->where('type', $event->type)
                ->whereDate('starts_at', $event->starts_at->toDateString())
                ->get();

            foreach ($alreadyInvited as $other) {
                foreach ($other->invitations()->whereIn('lead_id', $ids)->pluck('lead_id') as $id) {
                    $slots[$id][$slot] = ($slots[$id][$slot] ?? 0) + 1;
                }
            }
        }

        $merged = collect($slots)->filter(fn (array $s) => max($s) > 1)->count();

        $text = implode(' · ', $lines).'. Lead yang cocok akan menerima undangan (± '
            .config('crm.nurture.invite_merge_delay_minutes', 15).' menit lagi), lalu pengingat H-7, H-1, dan tindak lanjut H+1.';

        if ($merged > 0) {
            $text .= " {$merged} orang tua cocok dengan beberapa acara sejenis di tanggal yang sama; undangan & pengingat mereka digabung jadi satu pesan (undangan yang sudah terkirim sebelumnya tidak ikut digabung).";
        }

        return $text;
    }

    protected static function invite(Collection $events): void
    {
        $scheduler = app(NurtureScheduler::class);
        $total = 0;

        foreach ($events as $event) {
            $total += $scheduler->inviteEligibleLeads($event);
        }

        Notification::make()
            ->title($total > 0 ? "{$total} undangan masuk antrian" : 'Tidak ada lead baru yang cocok')
            ->body($total > 0
                ? 'Dikirim oleh scheduler ± '.config('crm.nurture.invite_merge_delay_minutes', 15).' menit lagi. '
                    .'Acara sejenis di tanggal yang sama untuk orang tua yang sama digabung jadi satu pesan.'
                : null)
            ->success()
            ->send();
    }
}
