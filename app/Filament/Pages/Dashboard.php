<?php

namespace App\Filament\Pages;

use App\Models\Lead;
use Filament\Forms\Components\Select;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Pages\Dashboard\Concerns\HasFiltersForm;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

/**
 * Dashboard PMB: satu filter (periode, tahun ajaran, jenjang) untuk semua widget,
 * di atas grid 12 kolom.
 */
class Dashboard extends BaseDashboard
{
    use HasFiltersForm;

    protected static ?string $title = 'Dashboard PMB';

    public const PERIODS = [
        '7' => '7 hari terakhir',
        '30' => '30 hari terakhir',
        '90' => '90 hari terakhir',
        '365' => '12 bulan terakhir',
        'all' => 'Semua waktu',
    ];

    public function filtersForm(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()
                ->columnSpanFull()
                ->columns(['default' => 1, 'md' => 3])
                ->schema([
                    Select::make('period')
                        ->label('Periode')
                        ->options(self::PERIODS)
                        ->default('30')
                        ->selectablePlaceholder(false),
                    Select::make('school_year')
                        ->label('Tahun ajaran')
                        ->options(fn () => Lead::query()
                            ->whereNotNull('school_year')
                            ->distinct()
                            ->orderBy('school_year')
                            ->pluck('school_year', 'school_year')
                            ->all())
                        ->placeholder('Semua tahun ajaran'),
                    Select::make('level')
                        ->label('Jenjang')
                        ->options(config('crm.levels'))
                        ->placeholder('Semua jenjang'),
                ]),
        ]);
    }

    public function getColumns(): int|array
    {
        return ['default' => 1, 'md' => 2, 'xl' => 12];
    }
}
