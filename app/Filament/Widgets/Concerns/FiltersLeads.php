<?php

namespace App\Filament\Widgets\Concerns;

use App\Filament\Pages\Dashboard;
use App\Models\Lead;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * Menerapkan filter halaman dashboard (periode, tahun ajaran, jenjang) ke query lead.
 */
trait FiltersLeads
{
    use InteractsWithPageFilters;

    protected function periodKey(): string
    {
        $period = (string) ($this->pageFilters['period'] ?? '30');

        return array_key_exists($period, Dashboard::PERIODS) ? $period : '30';
    }

    /** Jumlah hari periode, atau null untuk "Semua waktu". */
    protected function periodDays(): ?int
    {
        return $this->periodKey() === 'all' ? null : (int) $this->periodKey();
    }

    protected function periodStart(): ?Carbon
    {
        $days = $this->periodDays();

        return $days ? now()->subDays($days - 1)->startOfDay() : null;
    }

    protected function periodLabel(): string
    {
        return Dashboard::PERIODS[$this->periodKey()];
    }

    /** Lead sesuai filter tahun ajaran & jenjang, opsional dibatasi periode. */
    protected function leadQuery(bool $withinPeriod = true): Builder
    {
        $query = Lead::query();

        if ($year = $this->pageFilters['school_year'] ?? null) {
            $query->where('school_year', $year);
        }

        if ($level = $this->pageFilters['level'] ?? null) {
            $query->withLevel($level);
        }

        if ($withinPeriod && ($start = $this->periodStart())) {
            $query->where('created_at', '>=', $start);
        }

        return $query;
    }
}
