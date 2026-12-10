<?php

namespace App\Filament\Resources\MessageTemplates\Tables;

use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;

class MessageTemplatesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('id')
            ->paginated(false)
            ->columns([
                TextColumn::make('name')->label('Tahapan'),
                TextColumn::make('wa_template_name')->label('Template Meta')->fontFamily('mono'),
                TextColumn::make('category')
                    ->label('Kategori')
                    ->badge()
                    ->color(fn (string $state) => $state === 'utility' ? 'info' : 'warning'),
                TextColumn::make('body_example')->label('Isi')->limit(70)->wrap(),
                ToggleColumn::make('is_active')->label('Aktif'),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }
}
