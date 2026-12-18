<?php

namespace App\Filament\Resources\Leads\RelationManagers;

use App\Models\LeadStatusChange;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Jejak perubahan status lead (otomatis maupun oleh admin). */
class StatusChangesRelationManager extends RelationManager
{
    protected static string $relationship = 'statusChanges';

    protected static ?string $title = 'Riwayat status';

    protected static string|\BackedEnum|null $icon = Heroicon::OutlinedClock;

    public function table(Table $table): Table
    {
        $label = fn (?string $state) => config('crm.lead_statuses')[$state] ?? $state;

        return $table
            ->defaultSort('id', 'desc')
            ->paginated([10, 25])
            ->columns([
                TextColumn::make('created_at')->label('Waktu')->dateTime('d M Y H:i'),
                TextColumn::make('from')->label('Dari')->badge()->color('gray')->formatStateUsing($label)->placeholder('-'),
                TextColumn::make('to')->label('Menjadi')->badge()->formatStateUsing($label),
                TextColumn::make('reason')->label('Keterangan')->wrap()->placeholder('-'),
                TextColumn::make('user.name')
                    ->label('Oleh')
                    ->state(fn (LeadStatusChange $record) => $record->user?->name ?? 'Sistem'),
            ]);
    }
}
