<?php

namespace App\Filament\Resources\ScheduledMessages\Pages;

use App\Filament\Resources\ScheduledMessages\ScheduledMessageResource;
use App\Filament\Resources\ScheduledMessages\Tables\ScheduledMessagesTable;
use App\Services\MessageDispatcher;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;

class ListScheduledMessages extends ListRecords
{
    protected static string $resource = ScheduledMessageResource::class;

    protected function getHeaderActions(): array
    {
        return [
            // Sama dengan `php artisan crm:send-due-messages`; berguna di lokal saat cron belum jalan.
            Action::make('processQueue')
                ->label('Proses antrian sekarang')
                ->icon(Heroicon::OutlinedPlay)
                ->requiresConfirmation()
                ->modalDescription(fn () => trim(
                    'Semua pesan "Menunggu" yang sudah jatuh tempo akan dikirim sekarang. '
                    .ScheduledMessagesTable::dryRunNotice()
                ))
                ->action(function () {
                    $summary = app(MessageDispatcher::class)->dispatchDue();

                    Notification::make()
                        ->title($summary === [] ? 'Tidak ada pesan yang jatuh tempo' : 'Antrian diproses')
                        ->body(collect($summary)
                            ->map(fn ($n, $status) => ScheduledMessagesTable::statusLabel($status).": {$n}")
                            ->implode(' · '))
                        ->success()
                        ->send();
                }),
        ];
    }
}
