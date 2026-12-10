<?php

namespace App\Filament\Resources\Leads\Pages;

use App\Filament\Resources\Leads\LeadResource;
use App\Filament\Resources\ScheduledMessages\Tables\ScheduledMessagesTable;
use App\Models\MessageTemplate;
use App\Models\ScheduledMessage;
use App\Services\MessageDispatcher;
use App\Services\NurtureScheduler;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\Select;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;

class EditLead extends EditRecord
{
    protected static string $resource = LeadResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('resendWhatsapp')
                ->label('Kirim ulang WA')
                ->icon(Heroicon::OutlinedArrowPath)
                ->color('success')
                ->modalHeading('Kirim ulang pesan WhatsApp')
                ->modalDescription(fn () => trim(
                    'Ke '.$this->record->parent_name.' ('.$this->record->whatsapp.'). '
                    .ScheduledMessagesTable::dryRunNotice()
                ))
                ->modalSubmitActionLabel('Kirim')
                ->schema([
                    Select::make('message')
                        ->label('Pesan')
                        ->options(fn () => $this->resendOptions())
                        ->default(fn () => array_key_first($this->resendOptions()))
                        ->helperText('Pesan yang sudah terkirim tidak ditampilkan supaya tidak terkirim dua kali.')
                        ->required(),
                ])
                ->action(function (array $data) {
                    $dispatcher = app(MessageDispatcher::class);

                    if (str_starts_with($data['message'], 'new:')) {
                        $message = ScheduledMessage::create([
                            'lead_id' => $this->record->id,
                            'template_key' => substr($data['message'], 4),
                            'scheduled_at' => now(),
                            'status' => 'pending',
                        ]);
                        $status = $dispatcher->dispatchOne($message);
                    } else {
                        $message = $this->record->scheduledMessages()->findOrFail($data['message']);
                        $status = $message->status === 'pending'
                            ? $dispatcher->dispatchOne($message)
                            : $dispatcher->resend($message);
                    }

                    ScheduledMessagesTable::notifyResult($message, $status);
                })
                ->disabled(fn () => $this->resendOptions() === [])
                ->tooltip(fn () => $this->resendOptions() === [] ? 'Semua pesan untuk lead ini sudah terkirim.' : null),
            DeleteAction::make(),
        ];
    }

    /** @return array<int|string, string> pesan milik lead ini yang bisa (ulang) dikirim */
    protected function resendOptions(): array
    {
        $messages = $this->record->scheduledMessages()
            ->with('event')
            ->whereIn('status', ['pending', ...MessageDispatcher::RESENDABLE_STATUSES])
            ->orderBy('scheduled_at')
            ->get();

        $options = [];

        foreach ($messages as $message) {
            $label = MessageTemplate::KEYS[$message->template_key] ?? $message->template_key;

            if ($message->event) {
                $label .= ' · '.$message->event->name;
            }

            $options[$message->id] = $label.' — '.(ScheduledMessage::STATUSES[$message->status] ?? $message->status);
        }

        // Lead yang belum punya ucapan terima kasih sama sekali (mis. data lama / input manual).
        if (! $this->record->scheduledMessages()->where('template_key', 'thank_you')->exists()) {
            $options['new:thank_you'] = MessageTemplate::KEYS['thank_you'].' — belum pernah dibuat';
        }

        return $options;
    }

    /** Jika admin menandai berhenti / tidak berminat, batalkan pesan yang belum terkirim. */
    protected function afterSave(): void
    {
        if (! $this->record->canReceiveMessages()) {
            app(NurtureScheduler::class)->cancelPendingFor($this->record, 'Dibatalkan oleh admin (status/persetujuan diubah).');
        }
    }
}
