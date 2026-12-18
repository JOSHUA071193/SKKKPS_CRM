<?php

namespace App\Filament\Resources\Leads\RelationManagers;

use App\Filament\Support\WhatsAppReplyForm;
use App\Models\Lead;
use App\Models\WhatsappEvent;
use App\Services\WhatsAppConversation;
use Filament\Actions\Action;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Riwayat chat WhatsApp satu lead + tombol Balas (dengan balasan cepat).
 * Pesan dikirim dari nomor sekolah yang tersambung di menu Koneksi WhatsApp.
 */
class ConversationRelationManager extends RelationManager
{
    protected static string $relationship = 'whatsappEvents';

    protected static ?string $title = 'Percakapan WhatsApp';

    protected static string|\BackedEnum|null $icon = Heroicon::OutlinedChatBubbleLeftRight;

    public const STATUSES = [
        'sent' => 'Terkirim',
        'delivered' => 'Diterima',
        'read' => 'Dibaca',
        'failed' => 'Gagal',
        'simulated' => 'Simulasi',
    ];

    public static function getBadge(Model $ownerRecord, string $pageClass): ?string
    {
        /** @var Lead $ownerRecord */
        if ($ownerRecord->whatsappEvents()->needsReply()->exists()) {
            return 'Belum dibalas';
        }

        return app(WhatsAppConversation::class)->windowClosesAt($ownerRecord->whatsapp) ? 'Bisa dibalas' : null;
    }

    public static function getBadgeColor(Model $ownerRecord, string $pageClass): ?string
    {
        /** @var Lead $ownerRecord */
        return $ownerRecord->whatsappEvents()->needsReply()->exists() ? 'danger' : 'success';
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->poll('10s')
            ->paginated([10, 25, 50])
            ->emptyStateHeading('Belum ada percakapan')
            ->emptyStateDescription('Pesan masuk dari orang tua dan balasan tim PMB tampil di sini. Pesan template terjadwal ada di menu Antrian pesan.')
            ->columns([
                TextColumn::make('created_at')->label('Waktu')->dateTime('d M Y H:i'),
                TextColumn::make('direction')
                    ->label('Dari')
                    ->badge()
                    ->formatStateUsing(fn (string $state, WhatsappEvent $record) => match (true) {
                        $state === 'in' => 'Orang tua',
                        $record->type === 'menu' => 'Menu otomatis',
                        default => 'Tim PMB',
                    })
                    ->color(fn (string $state) => $state === 'out' ? 'info' : 'success'),
                TextColumn::make('body')
                    ->label('Pesan')
                    ->wrap()
                    ->limit(400)
                    ->placeholder(fn (WhatsappEvent $record) => '('.($record->type ?? 'tanpa teks').')'),
                TextColumn::make('status')
                    ->badge()
                    ->state(fn (WhatsappEvent $record) => $record->direction === 'in'
                        ? ($record->attention && ! $record->resolved_at ? 'belum_dibalas' : null)
                        : $record->status)
                    ->formatStateUsing(fn (string $state) => $state === 'belum_dibalas' ? 'Belum dibalas' : (self::STATUSES[$state] ?? $state))
                    ->color(fn (string $state) => match ($state) {
                        'read' => 'success',
                        'failed', 'belum_dibalas' => 'danger',
                        'simulated' => 'gray',
                        default => 'info',
                    })
                    ->placeholder('-'),
                TextColumn::make('error')->label('Keterangan')->wrap()->limit(150)->placeholder('-'),
            ])
            ->headerActions([
                $this->replyAction(),
            ]);
    }

    protected function replyAction(): Action
    {
        $closesAt = fn (): ?Carbon => app(WhatsAppConversation::class)->windowClosesAt($this->lead()->whatsapp);

        return Action::make('reply')
            ->label('Balas')
            ->icon(Heroicon::OutlinedPaperAirplane)
            ->color('success')
            ->disabled(fn () => $closesAt() === null)
            ->tooltip(fn () => $closesAt() === null
                ? 'WhatsApp hanya mengizinkan balasan teks dalam 24 jam setelah orang tua mengirim pesan. Di luar itu gunakan template (Kirim ulang WA).'
                : null)
            ->modalHeading(fn () => 'Balas '.$this->lead()->parent_name)
            ->modalDescription(fn () => 'Bisa dibalas sampai '.$closesAt()?->timezone(config('app.timezone'))->format('d M H:i')
                .'. Pesan langsung dikirim ke WhatsApp, walaupun mode simulasi sedang aktif.')
            ->modalSubmitActionLabel('Kirim')
            ->schema(WhatsAppReplyForm::schema(fn () => $this->lead()))
            ->action(fn (array $data) => WhatsAppReplyForm::send($this->lead()->whatsapp, $this->lead(), $data));
    }

    protected function lead(): Lead
    {
        /** @var Lead */
        return $this->getOwnerRecord();
    }
}
