<?php

namespace App\Filament\Widgets;

use App\Filament\Widgets\Concerns\FiltersLeads;
use Filament\Widgets\ChartWidget;

/**
 * Jawaban "Tahu SKKKPS dari" (satu lead bisa memilih beberapa).
 */
class LeadsBySourceChart extends ChartWidget
{
    use FiltersLeads;

    protected static ?int $sort = 4;

    protected ?string $heading = 'Tahu SKKKPS dari';

    protected ?string $description = 'Kanal promosi yang disebut orang tua';

    protected ?string $maxHeight = '340px';

    protected int|string|array $columnSpan = ['default' => 1, 'md' => 2, 'xl' => 6];

    protected function getData(): array
    {
        $options = config('crm.heard_from_options');
        $counts = $this->leadQuery()->pluck('heard_from')->flatten()->filter()->countBy()->sortDesc();

        return [
            'datasets' => [[
                'label' => 'Jawaban',
                'data' => $counts->values()->map(fn ($v) => (int) $v)->all(),
                'backgroundColor' => '#b9151d',
                'hoverBackgroundColor' => '#0b2a4a',
                'borderRadius' => 6,
                'borderSkipped' => false,
                'maxBarThickness' => 22,
            ]],
            'labels' => $counts->keys()->map(fn ($code) => $options[$code]['label'] ?? $code)->all(),
        ];
    }

    protected function getType(): string
    {
        return 'bar';
    }

    protected function getOptions(): array
    {
        return [
            'indexAxis' => 'y',
            'plugins' => ['legend' => ['display' => false]],
            'scales' => [
                'x' => ['beginAtZero' => true, 'ticks' => ['precision' => 0], 'border' => ['display' => false]],
                'y' => ['grid' => ['display' => false]],
            ],
        ];
    }
}
