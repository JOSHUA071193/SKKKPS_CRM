<?php

namespace App\Filament\Widgets;

use App\Filament\Widgets\Concerns\FiltersLeads;
use Filament\Widgets\ChartWidget;

class LeadsByLevelChart extends ChartWidget
{
    use FiltersLeads;

    protected static ?int $sort = 3;

    protected ?string $heading = 'Peminat per jenjang';

    protected ?string $description = 'Satu lead bisa memilih lebih dari satu jenjang';

    protected ?string $maxHeight = '300px';

    protected int|string|array $columnSpan = ['default' => 1, 'md' => 2, 'xl' => 4];

    protected function getData(): array
    {
        $levels = config('crm.levels');
        $counts = $this->leadQuery()->pluck('levels')->flatten()->countBy();

        return [
            'datasets' => [[
                'label' => 'Peminat',
                'data' => array_map(fn ($code) => (int) ($counts[$code] ?? 0), array_keys($levels)),
                'backgroundColor' => ['#0b2a4a', '#b9151d', '#2f6db5', '#f0a202', '#5b8c5a', '#7a5195'],
                'borderColor' => 'transparent',
                'hoverOffset' => 8,
            ]],
            'labels' => array_values($levels),
        ];
    }

    protected function getType(): string
    {
        return 'doughnut';
    }

    protected function getOptions(): array
    {
        return [
            'cutout' => '68%',
            'plugins' => [
                'legend' => [
                    'position' => 'bottom',
                    'labels' => ['usePointStyle' => true, 'pointStyle' => 'circle', 'padding' => 16],
                ],
            ],
            'scales' => [
                'x' => ['display' => false],
                'y' => ['display' => false],
            ],
        ];
    }
}
