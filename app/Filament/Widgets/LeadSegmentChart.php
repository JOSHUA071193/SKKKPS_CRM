<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\Leads\LeadResource;
use App\Filament\Resources\LongTermLeads\LongTermLeadResource;
use App\Filament\Widgets\Concerns\FiltersLeads;
use Filament\Widgets\Widget;

/**
 * Sebaran lead per segmen minat acara (A–D): satu batang tersegmentasi
 * (proporsi dari total lead) + legenda berisi arti segmen, tindak lanjut, dan jumlah.
 */
class LeadSegmentChart extends Widget
{
    use FiltersLeads;

    /** Blok yang lebih sempit dari ini tidak memuat label persen; persennya pindah ke legenda. */
    private const MIN_LABEL_SHARE = 8;

    protected static ?int $sort = 4;

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'filament.widgets.lead-segment-chart';

    protected function getViewData(): array
    {
        $row = $this->leadQuery()
            ->selectRaw('SUM(interest_open_house = 1 AND interest_kk_fair = 1) AS a')
            ->selectRaw('SUM(interest_open_house = 1 AND interest_kk_fair = 0) AS b')
            ->selectRaw('SUM(interest_open_house = 0 AND interest_kk_fair = 1) AS c')
            ->selectRaw('SUM(interest_open_house = 0 AND interest_kk_fair = 0) AS d')
            ->toBase()
            ->first();

        $counts = [
            'A' => (int) ($row->a ?? 0),
            'B' => (int) ($row->b ?? 0),
            'C' => (int) ($row->c ?? 0),
            'D' => (int) ($row->d ?? 0),
        ];
        $total = array_sum($counts);

        $segments = [];
        foreach (config('crm.segments') as $code => $label) {
            $share = $total > 0 ? $counts[$code] / $total * 100 : 0;

            $segments[] = [
                'code' => $code,
                // "A · Open House & KK Fair" → "Open House & KK Fair"
                'name' => trim(preg_replace('/^[A-Z]\s*·\s*/u', '', $label)),
                'hint' => config('crm.segment_hints')[$code] ?? null,
                'count' => $counts[$code],
                'share' => $share,
                'shareLabel' => $this->formatShare($share),
                'showLabelInBar' => $share >= self::MIN_LABEL_SHARE,
                'url' => $this->segmentUrl($code),
            ];
        }

        return [
            'segments' => $segments,
            'total' => $total,
            'periodLabel' => $this->periodLabel(),
        ];
    }

    /**
     * Daftar lead segmen ini, membawa filter dashboard (periode, tahun ajaran, jenjang)
     * supaya jumlah di daftar sama dengan angka di kartu.
     * Segmen D → menu "Lead jangka panjang (D)"; A–C → Leads difilter segmennya.
     */
    private function segmentUrl(string $code): string
    {
        $filters = [];

        if ($year = $this->pageFilters['school_year'] ?? null) {
            $filters['school_year'] = ['value' => $year];
        }

        if ($level = $this->pageFilters['level'] ?? null) {
            $filters['levels'] = ['values' => [$level]];
        }

        if ($start = $this->periodStart()) {
            $filters['created_at'] = ['from' => $start->toDateString()];
        }

        if ($code === 'D') {
            return LongTermLeadResource::getUrl('index', $filters ? ['filters' => $filters] : []);
        }

        $filters['segment'] = ['value' => $code];

        return LeadResource::getUrl('index', ['filters' => $filters]);
    }

    private function formatShare(float $share): string
    {
        if ($share > 0 && $share < 1) {
            return '<1%';
        }

        return round($share).'%';
    }
}
