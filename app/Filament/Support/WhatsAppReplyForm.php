<?php

namespace App\Filament\Support;

use App\Filament\Pages\WhatsAppConnection;
use App\Models\Lead;
use App\Models\QuickReply;
use App\Models\WhatsappEvent;
use App\Services\WhatsAppConversation;
use Closure;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Schemas\Components\Utilities\Set;

/**
 * Formulir "Balas" WhatsApp yang sama di halaman lead, daftar Belum dibalas, dan Koneksi WhatsApp:
 * pilih balasan cepat (opsional) → teks terisi → boleh diubah → kirim.
 */
class WhatsAppReplyForm
{
    /**
     * @param  Closure(): ?Lead  $lead
     * @return array<int, mixed>
     */
    public static function schema(Closure $lead): array
    {
        return [
            Select::make('quick_reply_id')
                ->label('Balasan cepat')
                ->placeholder('Tulis sendiri')
                ->options(fn () => QuickReply::query()->active()->get()->mapWithKeys(fn (QuickReply $reply) => [
                    $reply->id => $reply->title.($reply->isIncomplete() ? ' (belum lengkap)' : ''),
                ]))
                ->live()
                ->afterStateUpdated(function (?string $state, Set $set) use ($lead) {
                    if ($state) {
                        $set('text', QuickReply::find($state)?->render($lead()));
                    }
                }),
            Textarea::make('text')
                ->label('Pesan')
                ->rows(8)
                ->maxLength(2000)
                ->required()
                ->rule(fn () => function (string $attribute, mixed $value, Closure $fail) {
                    if (QuickReply::hasUnfilledPart($value)) {
                        $fail('Masih ada bagian [ … ] yang belum dilengkapi. Ganti dengan informasi sebenarnya sebelum mengirim.');
                    }
                })
                ->helperText('Teks dari balasan cepat boleh diubah dulu sebelum dikirim.'),
        ];
    }

    /** @param  array{text: string, quick_reply_id?: string|int|null}  $data */
    public static function send(string $to, ?Lead $lead, array $data): WhatsappEvent
    {
        $event = app(WhatsAppConversation::class)->sendText($to, $data['text'], $lead);
        $quickReply = filled($data['quick_reply_id'] ?? null) ? QuickReply::find($data['quick_reply_id']) : null;

        if ($event->status === 'sent' && $lead && $quickReply?->set_status) {
            $lead->advanceStatus($quickReply->set_status, 'Balasan cepat: '.$quickReply->title);
        }

        WhatsAppConnection::notifySent($event);

        return $event;
    }
}
