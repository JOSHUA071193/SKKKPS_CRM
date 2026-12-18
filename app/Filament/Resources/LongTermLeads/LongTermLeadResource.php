<?php

namespace App\Filament\Resources\LongTermLeads;

use App\Filament\Resources\Leads\Tables\LeadsTable;
use App\Filament\Resources\LongTermLeads\Pages\ListLongTermLeads;
use App\Models\Lead;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Menu "Lead jangka panjang (D)": lead segmen D (belum minat Open House / KK Fair).
 * Tidak ikut undangan acara, jadi perlu dirawat manual oleh tim PMB.
 * Hanya halaman daftar; edit & chat memakai halaman Leads.
 */
class LongTermLeadResource extends Resource
{
    protected static ?string $model = Lead::class;

    protected static ?string $slug = 'leads-jangka-panjang';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClock;

    protected static string|UnitEnum|null $navigationGroup = 'CRM';

    protected static ?string $navigationParentItem = 'Leads';

    protected static ?string $navigationLabel = 'Jangka panjang (D)';

    protected static ?string $modelLabel = 'lead jangka panjang';

    protected static ?string $pluralModelLabel = 'Lead jangka panjang (segmen D)';

    protected static ?int $navigationSort = 1;

    protected static bool $isGloballySearchable = false;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->inSegment('D');
    }

    public static function table(Table $table): Table
    {
        return LeadsTable::configure($table);
    }

    public static function getNavigationBadge(): ?string
    {
        $count = Lead::query()->inSegment('D')->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'gray';
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListLongTermLeads::route('/'),
        ];
    }
}
