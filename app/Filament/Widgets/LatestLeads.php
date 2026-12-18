<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\Leads\LeadResource;
use App\Filament\Widgets\Concerns\FiltersLeads;
use App\Models\Lead;
use App\Support\Phone;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

class LatestLeads extends TableWidget
{
    use FiltersLeads;

    protected static ?int $sort = 7;

    protected static ?string $heading = 'Lead terbaru';

    protected int|string|array $columnSpan = 'full';

    public function table(Table $table): Table
    {
        return $table
            ->query(fn () => $this->leadQuery(false)->latest()->limit(8))
            ->paginated(false)
            ->headerActions([
                Action::make('all')
                    ->label('Lihat semua lead')
                    ->icon(Heroicon::OutlinedArrowRight)
                    ->link()
                    ->url(LeadResource::getUrl('index')),
            ])
            ->columns([
                TextColumn::make('created_at')
                    ->label('Masuk')
                    ->since()
                    ->tooltip(fn (Lead $record) => $record->created_at?->format('d M Y H:i')),
                TextColumn::make('parent_name')
                    ->label('Orang tua')
                    ->weight('semibold')
                    ->description(fn (Lead $record) => '+'.Phone::display($record->whatsapp)),
                TextColumn::make('levels')
                    ->label('Jenjang')
                    ->badge(),
                TextColumn::make('school_year')
                    ->label('Tahun ajaran')
                    ->placeholder('-'),
                TextColumn::make('heard_from')
                    ->label('Tahu dari')
                    ->formatStateUsing(fn (?string $state) => config('crm.heard_from_options')[$state]['label'] ?? $state)
                    ->badge()
                    ->color('gray')
                    ->limitList(2)
                    ->placeholder('-'),
                TextColumn::make('status')
                    ->formatStateUsing(fn (string $state) => config('crm.lead_statuses')[$state] ?? $state)
                    ->badge()
                    ->color(fn (string $state) => match ($state) {
                        'dihubungi' => 'info',
                        'tertarik', 'konsultasi' => 'warning',
                        'hadir_acara' => 'primary',
                        'daftar_pmb', 'diterima' => 'success',
                        'tidak_berminat' => 'danger',
                        default => 'gray',
                    }),
            ])
            ->recordActions([
                Action::make('chat')
                    ->label('Chat')
                    ->icon(Heroicon::OutlinedChatBubbleLeftRight)
                    ->color('success')
                    ->url(fn (Lead $record) => $record->whatsappUrl(
                        'Halo Bapak/Ibu '.$record->parent_name.', kami dari tim PMB '.config('crm.school_short').'.'
                    ), shouldOpenInNewTab: true),
                Action::make('open')
                    ->label('Buka')
                    ->icon(Heroicon::OutlinedEye)
                    ->color('gray')
                    ->url(fn (Lead $record) => LeadResource::getUrl('edit', ['record' => $record])),
            ])
            ->emptyStateHeading('Belum ada lead')
            ->emptyStateDescription('Lead dari landing page akan muncul di sini.');
    }
}
