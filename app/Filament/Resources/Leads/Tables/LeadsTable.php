<?php

namespace App\Filament\Resources\Leads\Tables;

use App\Filament\Resources\Leads\LeadResource;
use App\Models\Lead;
use App\Support\Phone;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Support\Colors\Color;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\SelectColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class LeadsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->striped()
            ->columns([
                TextColumn::make('created_at')
                    ->label('Masuk')
                    ->dateTime('d M Y H:i')
                    ->sortable(),
                TextColumn::make('parent_name')
                    ->label('Orang tua')
                    ->searchable()
                    ->sortable(),
                // Segmen tepat di samping nama; warnanya sama dengan grafik segmen di dashboard.
                TextColumn::make('segment')
                    ->label('Segmen')
                    ->state(fn (Lead $record) => $record->segment())
                    ->badge()
                    ->color(fn (string $state) => Color::hex(config('crm.segment_colors')[$state] ?? '#9aa5b1'))
                    ->tooltip(fn (string $state) => config('crm.segments')[$state] ?? null)
                    ->toggleable(),
                TextColumn::make('whatsapp')
                    ->label('WhatsApp')
                    ->formatStateUsing(fn (?string $state) => Phone::display($state))
                    ->url(fn (Lead $record) => $record->whatsappUrl(), shouldOpenInNewTab: true)
                    ->color('success')
                    ->searchable(),
                TextColumn::make('levels')
                    ->label('Jenjang')
                    ->badge(),
                TextColumn::make('school_year')
                    ->label('Tahun ajaran')
                    ->sortable()
                    ->toggleable(),
                TextColumn::make('heard_from')
                    ->label('Tahu dari')
                    ->formatStateUsing(fn (?string $state) => config('crm.heard_from_options')[$state]['label'] ?? $state)
                    ->badge()
                    ->color('info')
                    ->tooltip(fn (Lead $record) => $record->heardFromLabel())
                    ->toggleable(),
                TextColumn::make('source')
                    ->label('Sumber link')
                    ->formatStateUsing(fn (?string $state) => config('crm.sources')[$state] ?? $state)
                    ->badge()
                    ->color('gray')
                    ->toggleable(isToggledHiddenByDefault: true),
                IconColumn::make('interest_open_house')
                    ->label('Open House')
                    ->boolean()
                    ->toggleable(),
                IconColumn::make('interest_kk_fair')
                    ->label('KK Fair')
                    ->boolean()
                    ->toggleable(),
                SelectColumn::make('status')
                    ->options(config('crm.lead_statuses'))
                    ->selectablePlaceholder(false)
                    ->sortable(),
                TextColumn::make('last_contacted_at')
                    ->label('Terakhir dihubungi')
                    ->since()
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('current_school')
                    ->label('Asal sekolah')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('utm_campaign')
                    ->label('Kampanye')
                    ->toggleable(isToggledHiddenByDefault: true),
                IconColumn::make('opted_out_at')
                    ->label('STOP')
                    ->boolean()
                    ->getStateUsing(fn (Lead $record) => $record->opted_out_at !== null)
                    ->trueColor('danger')
                    ->falseColor('gray')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('levels')
                    ->label('Jenjang')
                    ->options(config('crm.levels'))
                    ->multiple()
                    ->query(fn (Builder $query, array $data): Builder => $query->when(
                        $data['values'] ?? [],
                        fn (Builder $q, array $values) => $q->where(function (Builder $q) use ($values) {
                            foreach ($values as $level) {
                                $q->orWhereJsonContains('levels', $level);
                            }
                        }),
                    )),
                SelectFilter::make('school_year')
                    ->label('Tahun ajaran')
                    ->options(fn () => Lead::query()->whereNotNull('school_year')->distinct()->orderBy('school_year')->pluck('school_year', 'school_year')->all()),
                SelectFilter::make('status')
                    ->options(config('crm.lead_statuses'))
                    ->multiple(),
                SelectFilter::make('heard_from')
                    ->label('Tahu dari')
                    ->options(fn () => collect(config('crm.heard_from_options'))->map(fn ($o) => $o['label'])->all())
                    ->multiple()
                    ->query(fn (Builder $query, array $data): Builder => $query->when(
                        $data['values'] ?? [],
                        fn (Builder $q, array $values) => $q->where(function (Builder $q) use ($values) {
                            foreach ($values as $code) {
                                $q->orWhereJsonContains('heard_from', $code);
                            }
                        }),
                    )),
                SelectFilter::make('source')
                    ->label('Sumber link')
                    ->options(config('crm.sources'))
                    ->multiple(),
                SelectFilter::make('segment')
                    ->label('Segmen minat acara')
                    ->options(config('crm.segments'))
                    ->query(fn (Builder $query, array $data): Builder => $query->when(
                        $data['value'] ?? null,
                        fn (Builder $q, string $segment) => $q->inSegment($segment),
                    )),
                TernaryFilter::make('interest_open_house')->label('Minat Open House'),
                TernaryFilter::make('interest_kk_fair')->label('Minat KK Fair'),
                Filter::make('created_at')
                    ->label('Tanggal masuk')
                    ->schema([
                        DatePicker::make('from')->label('Dari tanggal'),
                        DatePicker::make('until')->label('Sampai tanggal'),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['from'] ?? null, fn (Builder $q, $date) => $q->whereDate('created_at', '>=', $date))
                        ->when($data['until'] ?? null, fn (Builder $q, $date) => $q->whereDate('created_at', '<=', $date)))
                    ->indicateUsing(function (array $data): array {
                        $indicators = [];
                        if ($data['from'] ?? null) {
                            $indicators[] = 'Dari '.$data['from'];
                        }
                        if ($data['until'] ?? null) {
                            $indicators[] = 'Sampai '.$data['until'];
                        }

                        return $indicators;
                    }),
            ])
            ->recordActions([
                Action::make('chat')
                    ->label('Chat')
                    ->icon(Heroicon::OutlinedChatBubbleLeftRight)
                    ->color('success')
                    ->tooltip('Riwayat chat & balas dari nomor sekolah')
                    // Buka tab Percakapan WhatsApp di halaman lead (relation manager pertama).
                    ->url(fn (Lead $record) => LeadResource::getUrl('edit', ['record' => $record, 'relation' => '0'])),
                // Selalu ke halaman edit Leads, juga saat tabel dipakai di menu "Lead jangka panjang (D)".
                EditAction::make()
                    ->url(fn (Lead $record) => LeadResource::getUrl('edit', ['record' => $record])),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('setStatus')
                        ->label('Ubah status')
                        ->icon(Heroicon::OutlinedQueueList)
                        ->schema([
                            Select::make('status')
                                ->options(config('crm.lead_statuses'))
                                ->required(),
                        ])
                        ->action(function (Collection $records, array $data) {
                            $records->each->update(['status' => $data['status']]);

                            Notification::make()
                                ->title($records->count().' lead diperbarui')
                                ->success()
                                ->send();
                        })
                        ->deselectRecordsAfterCompletion(),
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
