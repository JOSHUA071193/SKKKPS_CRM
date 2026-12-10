<?php

namespace App\Filament\Resources\ScheduledMessages\Tables;

use App\Models\MessageTemplate;
use App\Models\ScheduledMessage;
use App\Services\MessageDispatcher;
use App\Services\WhatsAppClient;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Collection;

class ScheduledMessagesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('scheduled_at', 'desc')
            ->modifyQueryUsing(fn ($query) => $query->with(['lead', 'event']))
            ->columns([
                TextColumn::make('scheduled_at')
                    ->label('Jadwal')
                    ->dateTime('d M Y H:i')
                    ->sortable(),
                TextColumn::make('lead.parent_name')
                    ->label('Lead')
                    ->description(fn (ScheduledMessage $record) => $record->lead?->whatsapp)
                    ->searchable(),
                TextColumn::make('template_key')
                    ->label('Pesan')
                    ->formatStateUsing(fn (string $state) => MessageTemplate::KEYS[$state] ?? $state)
                    ->description(fn (ScheduledMessage $record) => $record->event?->name),
                TextColumn::make('status')
                    ->formatStateUsing(fn (string $state) => ScheduledMessage::STATUSES[$state] ?? $state)
                    ->badge()
                    ->color(fn (string $state) => match ($state) {
                        'pending' => 'warning',
                        'sent', 'delivered' => 'info',
                        'read' => 'success',
                        'failed' => 'danger',
                        default => 'gray',
                    }),
                TextColumn::make('attempts')
                    ->label('Percobaan')
                    ->alignCenter()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('sent_at')
                    ->label('Dikirim')
                    ->dateTime('d M H:i')
                    ->placeholder('-'),
                TextColumn::make('read_at')
                    ->label('Dibaca')
                    ->dateTime('d M H:i')
                    ->placeholder('-')
                    ->toggleable(),
                TextColumn::make('error')
                    ->label('Keterangan')
                    ->limit(60)
                    ->tooltip(fn (ScheduledMessage $record) => $record->error)
                    ->placeholder('-')
                    ->toggleable(),
            ])
            ->filters([
                SelectFilter::make('status')->options(ScheduledMessage::STATUSES)->multiple(),
                SelectFilter::make('template_key')->label('Pesan')->options(MessageTemplate::KEYS),
            ])
            ->recordActions([
                Action::make('sendNow')
                    ->label('Kirim sekarang')
                    ->icon(Heroicon::OutlinedPaperAirplane)
                    ->visible(fn (ScheduledMessage $record) => $record->status === 'pending')
                    ->requiresConfirmation()
                    ->modalDescription(fn () => static::dryRunNotice())
                    ->action(function (ScheduledMessage $record) {
                        $status = app(MessageDispatcher::class)->dispatchOne($record);

                        static::notifyResult($record, $status);
                    }),
                Action::make('resend')
                    ->label('Kirim ulang')
                    ->icon(Heroicon::OutlinedArrowPath)
                    ->color('warning')
                    ->visible(fn (ScheduledMessage $record) => in_array($record->status, MessageDispatcher::RESENDABLE_STATUSES, true))
                    ->requiresConfirmation()
                    ->modalHeading('Kirim ulang pesan ini?')
                    ->modalDescription(fn (ScheduledMessage $record) => trim(
                        '"'.(MessageTemplate::KEYS[$record->template_key] ?? $record->template_key).'" ke '
                        .($record->lead?->parent_name ?? '-').' ('.($record->lead?->whatsapp ?? '-').') akan dikirim sekarang. '
                        .static::dryRunNotice()
                    ))
                    ->modalSubmitActionLabel('Ya, kirim ulang')
                    ->action(function (ScheduledMessage $record) {
                        $status = app(MessageDispatcher::class)->resend($record);

                        static::notifyResult($record, $status);
                    }),
                Action::make('cancel')
                    ->label('Batalkan')
                    ->icon(Heroicon::OutlinedXMark)
                    ->color('danger')
                    ->visible(fn (ScheduledMessage $record) => $record->status === 'pending')
                    ->requiresConfirmation()
                    ->action(fn (ScheduledMessage $record) => $record->update([
                        'status' => 'cancelled',
                        'error' => 'Dibatalkan manual oleh admin.',
                    ])),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('resendSelected')
                        ->label('Kirim ulang yang dipilih')
                        ->icon(Heroicon::OutlinedArrowPath)
                        ->color('warning')
                        ->requiresConfirmation()
                        ->modalDescription(fn () => trim(
                            'Yang diproses hanya pesan berstatus Menunggu, Gagal, Dilewati, Dibatalkan, atau Simulasi. '
                            .'Pesan yang sudah terkirim tidak dikirim dua kali. '.static::dryRunNotice()
                        ))
                        ->action(function (Collection $records) {
                            $dispatcher = app(MessageDispatcher::class);
                            $summary = [];

                            foreach ($records as $record) {
                                if ($record->status === 'pending') {
                                    $label = static::statusLabel($dispatcher->dispatchOne($record));
                                } elseif (in_array($record->status, MessageDispatcher::RESENDABLE_STATUSES, true)) {
                                    $label = static::statusLabel($dispatcher->resend($record));
                                } else {
                                    $label = 'Dilewati (sudah terkirim)';
                                }

                                $summary[$label] = ($summary[$label] ?? 0) + 1;
                            }

                            Notification::make()
                                ->title('Kirim ulang selesai')
                                ->body(collect($summary)->map(fn ($n, $label) => "{$label}: {$n}")->implode(' · '))
                                ->success()
                                ->send();
                        })
                        ->deselectRecordsAfterCompletion(),
                ]),
            ]);
    }

    /** Notifikasi hasil kirim satu pesan (dipakai juga di halaman Ubah lead). */
    public static function notifyResult(ScheduledMessage $record, string $status): void
    {
        $record->refresh();

        $notification = match ($status) {
            'sent' => Notification::make()
                ->title('Pesan terkirim ke WhatsApp')
                ->success(),
            'simulated' => Notification::make()
                ->title('Simulasi: pesan tidak benar-benar dikirim')
                ->body('WhatsApp Cloud API belum aktif (WA_DRY_RUN=true atau WA_PHONE_NUMBER_ID / WA_ACCESS_TOKEN masih kosong). Isi pesan dicatat di storage/logs/laravel.log.')
                ->warning(),
            'retry' => Notification::make()
                ->title('Gagal terkirim, dicoba lagi otomatis 15 menit lagi')
                ->body($record->error)
                ->warning(),
            default => Notification::make()
                ->title('Hasil: '.static::statusLabel($status))
                ->body($record->error)
                ->danger(),
        };

        $notification->persistent()->send();
    }

    public static function statusLabel(string $status): string
    {
        return $status === 'retry'
            ? 'Dicoba ulang nanti'
            : (ScheduledMessage::STATUSES[$status] ?? $status);
    }

    public static function dryRunNotice(): string
    {
        if (config('crm.whatsapp.dry_run') || ! app(WhatsAppClient::class)->isConfigured()) {
            return 'Catatan: WhatsApp Cloud API belum aktif, jadi pesan hanya disimulasikan (tidak sampai ke HP).';
        }

        return '';
    }
}
