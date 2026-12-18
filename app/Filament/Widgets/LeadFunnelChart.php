<?php

namespace App\Filament\Widgets;

use App\Filament\Widgets\Concerns\FiltersLeads;
use Filament\Widgets\ChartWidget;

/**
 * Funnel kumulatif: berapa lead yang SUDAH mencapai minimal tahap tertentu,
 * beserta persentasenya terhadap total lead.
 */
class LeadFunnelChart extends ChartWidget
{
    use FiltersLeads;

    protected static ?int $sort = 6;

    protected ?string $heading = 'Funnel PMB';

    protected ?string $description = 'Persentase dari total lead pada periode ini';

    protected ?string $maxHeight = '340px';

    protected int|string|array $columnSpan = ['default' => 1, 'md' => 2, 'xl' => 6];

    protected function getData(): array
    {
        $statuses = config('crm.lead_statuses');
        unset($statuses['tidak_berminat']);
        $order = array_keys($statuses);

        $counts = $this->leadQuery()
            ->whereIn('status', $order)
            ->selectRaw('status, COUNT(*) as c')
            ->groupBy('status')
            ->pluck('c', 'status');

        $total = (int) $this->leadQuery()->count();
        $data = [];
        $labels = [];

        foreach ($order as $i => $status) {
            $value = (int) collect(array_slice($order, $i))->sum(fn ($s) => $counts[$s] ?? 0);
            $data[] = $value;
            // Label 2 baris: nama tahap + persentase
            $labels[] = [$statuses[$status], $total > 0 ? round($value / $total * 100).'%' : '0%'];
        }

        return [
            'datasets' => [[
                'label' => 'Lead',
                'data' => $data,
                'backgroundColor' => ['#d6e0ec', '#b3c4d7', '#8fa7c2', '#6a89ab', '#46709e', '#24507f', '#0b2a4a'],
                'borderRadius' => 8,
                'borderSkipped' => false,
                'maxBarThickness' => 56,
            ]],
            'labels' => $labels,
        ];
    }

    protected function getType(): string
    {
        return 'bar';
    }

    protected function getOptions(): array
    {
        return [
            'plugins' => ['legend' => ['display' => false]],
            'scales' => [
                'x' => ['grid' => ['display' => false]],
                'y' => ['beginAtZero' => true, 'ticks' => ['precision' => 0], 'border' => ['display' => false]],
            ],
        ];
    }
}
