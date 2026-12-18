<?php

namespace App\Filament\Pages;

use App\Filament\Resources\Leads\LeadResource;
use App\Filament\Support\WhatsAppReplyForm;
use App\Models\WhatsappEvent;
use App\Services\WhatsAppConversation;
use App\Support\Phone;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Collection;
use UnitEnum;

/**
 * Pesan masuk yang perlu ditangani staf: orang tua memilih "Chat dengan admin",
 * atau pertanyaan yang tidak bisa dijawab otomatis. Hilang dari daftar begitu dibalas.
 */
class WhatsAppInbox extends Page implements HasTable
{
    use InteractsWithTable;

    protected static ?string $slug = 'whatsapp/belum-dibalas';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedInboxArrowDown;

    protected static string|UnitEnum|null $navigationGroup = 'WhatsApp';

    protected static ?string $navigationLabel = 'Belum dibalas';

    protected static ?string $title = 'Pesan belum dibalas';

    protected static ?int $navigationSort = 1;

    public static function getNavigationBadge(): ?string
    {
        $count = WhatsappEvent::query()->needsReply()->distinct()->count('from');

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    public function table(Table $table): Table
    {
        $conversation = fn (): WhatsAppConversation => app(WhatsAppConversation::class);

        return $table
            ->query(WhatsappEvent::query()->needsReply()->with('lead'))
            ->defaultSort('id', 'desc')
            ->poll('10s')
            ->description('Orang tua yang memilih "Chat dengan admin" atau bertanya di luar pilihan menu. Pesan hilang dari daftar setelah dibalas.')
            ->emptyStateHeading('Semua pesan sudah ditangani')
            ->emptyStateIcon(Heroicon::OutlinedCheckCircle)
            ->columns([
                TextColumn::make('created_at')->label('Masuk')->since()->tooltip(fn (WhatsappEvent $r) => $r->created_at->format('d M Y H:i')),
                TextColumn::make('sender')
                    ->label('Pengirim')
                    ->state(fn (WhatsappEvent $r) => $r->lead?->parent_name ?? 'Belum terdaftar')
                    ->description(fn (WhatsappEvent $r) => Phone::display($r->from))
                    ->weight('medium'),
                TextColumn::make('attention')
                    ->label('Jenis')
                    ->badge()
                    ->formatStateUsing(fn (string $state) => WhatsappEvent::ATTENTIONS[$state] ?? $state)
                    ->color(fn (string $state) => $state === 'minta_admin' ? 'warning' : 'info'),
                TextColumn::make('body')
                    ->label('Pesan')
                    ->wrap()
                    ->limit(200)
                    ->placeholder(fn (WhatsappEvent $r) => '('.($r->type ?? 'tanpa teks').')'),
                TextColumn::make('window')
                    ->label('Batas balas')
                    ->state(function (WhatsappEvent $r) use ($conversation) {
                        $closes = $conversation()->windowClosesAt($r->from);

                        return $closes ? 'Sampai '.$closes->timezone(config('app.timezone'))->format('d M H:i') : 'Lewat 24 jam';
                    })
                    ->badge()
                    ->color(fn (string $state) => str_starts_with($state, 'Lewat') ? 'danger' : 'success'),
            ])
            ->filters([
                SelectFilter::make('attention')->label('Jenis')->options(WhatsappEvent::ATTENTIONS),
            ])
            ->recordActions([
                Action::make('reply')
                    ->label('Balas')
                    ->icon(Heroicon::OutlinedPaperAirplane)
                    ->color('success')
                    ->visible(fn (WhatsappEvent $r) => $conversation()->windowClosesAt($r->from) !== null)
                    ->modalHeading(fn (WhatsappEvent $r) => 'Balas '.($r->lead?->parent_name ?? Phone::display($r->from)))
                    ->modalDescription(fn (WhatsappEvent $r) => 'Pesan orang tua: "'.str($r->body ?? '-')->limit(200).'"')
                    ->modalSubmitActionLabel('Kirim')
                    ->schema(fn (WhatsappEvent $record) => WhatsAppReplyForm::schema(fn () => $record->lead))
                    ->action(fn (WhatsappEvent $record, array $data) => WhatsAppReplyForm::send($record->from, $record->lead, $data)),
                Action::make('openLead')
                    ->label('Lead')
                    ->icon(Heroicon::OutlinedUser)
                    ->color('gray')
                    ->visible(fn (WhatsappEvent $r) => $r->lead !== null)
                    ->url(fn (WhatsappEvent $r) => LeadResource::getUrl('edit', ['record' => $r->lead, 'relation' => '0'])),
                Action::make('resolve')
                    ->label('Selesai')
                    ->icon(Heroicon::OutlinedCheck)
                    ->color('gray')
                    ->tooltip('Tandai sudah ditangani tanpa membalas lewat CRM (mis. sudah ditelepon).')
                    ->action(function (WhatsappEvent $record) use ($conversation) {
                        $conversation()->markResolved($record->from);
                        Notification::make()->title('Ditandai selesai')->success()->send();
                    }),
            ])
            ->toolbarActions([
                BulkAction::make('resolveSelected')
                    ->label('Tandai selesai')
                    ->icon(Heroicon::OutlinedCheck)
                    ->action(fn (Collection $records) => $records->pluck('from')->unique()->each(fn ($from) => $conversation()->markResolved($from)))
                    ->deselectRecordsAfterCompletion(),
            ]);
    }
}
