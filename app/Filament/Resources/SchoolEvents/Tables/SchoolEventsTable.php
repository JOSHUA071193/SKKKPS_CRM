<?php

namespace App\Filament\Resources\SchoolEvents\Tables;

use App\Models\SchoolEvent;
use App\Services\NurtureScheduler;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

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
                    ->modalDescription(function (SchoolEvent $record) {
                        $count = app(NurtureScheduler::class)->eligibleLeadsQuery($record)->count();

                        $year = $record->school_year ? " (tahun ajaran {$record->school_year})" : '';

                        return "{$count} lead{$year} yang cocok dan belum diundang akan menerima undangan, "
                            .'lalu otomatis dijadwalkan pengingat H-7, H-1, dan tindak lanjut H+1. Lanjutkan?';
                    })
                    ->modalSubmitActionLabel('Ya, kirim undangan')
                    ->action(function (SchoolEvent $record) {
                        $count = app(NurtureScheduler::class)->inviteEligibleLeads($record);

                        Notification::make()
                            ->title($count > 0 ? "{$count} lead diundang" : 'Tidak ada lead baru yang cocok')
                            ->body($count > 0 ? 'Pesan masuk antrian dan dikirim oleh scheduler.' : null)
                            ->success()
                            ->send();
                    }),
                EditAction::make(),
            ]);
    }
}
