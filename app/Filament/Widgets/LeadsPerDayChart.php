<?php

namespace App\Filament\Widgets;

use App\Filament\Widgets\Concerns\FiltersLeads;
use Filament\Widgets\ChartWidget;

class LeadsPerDayChart extends ChartWidget
{
    use FiltersLeads;

    protected static ?int $sort = 2;

    protected ?string $heading = 'Tren lead masuk';

    protected ?string $maxHeight = '300px';

    protected int|string|array $columnSpan = ['default' => 1, 'md' => 2, 'xl' => 8];

    public function getDescription(): ?string
    {
        return $this->periodLabel().' · '.number_format($this->leadQuery()->count(), 0, ',', '.').' lead';
    }

    protected function getData(): array
    {
        $start = $this->periodStart()
            ?? optional($this->leadQuery(false)->min('created_at'), fn ($d) => \Illuminate\Support\Carbon::parse($d)->startOfDay())
            ?? now()->subDays(29)->startOfDay();

        $totalDays = (int) $start->diffInDays(now()->startOfDay()) + 1;
        $weekly = $totalDays > 92; // lebih dari ~3 bulan → dikelompokkan per minggu

        $dates = $this->leadQuery()->where('created_at', '>=', $start)->pluck('created_at');

        $labels = [];
        $data = [];

        if ($weekly) {
            $counts = $dates->countBy(fn ($d) => $d->copy()->startOfWeek()->toDateString());
            for ($week = $start->copy()->startOfWeek(); $week->lte(now()); $week->addWeek()) {
                $labels[] = $week->format('d/m');
                $data[] = (int) ($counts[$week->toDateString()] ?? 0);
            }
        } else {
            $counts = $dates->countBy(fn ($d) => $d->toDateString());
            for ($day = $start->copy(); $day->lte(now()); $day->addDay()) {
                $labels[] = $day->format('d/m');
                $data[] = (int) ($counts[$day->toDateString()] ?? 0);
            }
        }

        return [
            'datasets' => [[
                'label' => $weekly ? 'Lead per minggu' : 'Lead per hari',
                'data' => $data,
                'borderColor' => '#0b2a4a',
                'backgroundColor' => 'rgba(11, 42, 74, 0.10)',
                'borderWidth' => 2.5,
                'fill' => 'origin',
                'tension' => 0.35,
                'pointRadius' => 0,
                'pointHoverRadius' => 5,
                'pointHoverBackgroundColor' => '#b9151d',
            ]],
            'labels' => $labels,
        ];
    }

    protected function getType(): string
    {
        return 'line';
    }

    protected function getOptions(): array
    {
        return [
            'interaction' => ['mode' => 'index', 'intersect' => false],
            'plugins' => ['legend' => ['display' => false]],
            'scales' => [
                'x' => ['grid' => ['display' => false], 'ticks' => ['maxTicksLimit' => 10, 'autoSkip' => true]],
                'y' => ['beginAtZero' => true, 'ticks' => ['precision' => 0], 'border' => ['display' => false]],
            ],
        ];
    }
}
