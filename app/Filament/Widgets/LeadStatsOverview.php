<?php

namespace App\Filament\Widgets;

use App\Filament\Widgets\Concerns\FiltersLeads;
use App\Models\EventInvitation;
use App\Models\ScheduledMessage;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class LeadStatsOverview extends StatsOverviewWidget
{
    use FiltersLeads;

    protected static ?int $sort = 1;

    protected int|string|array $columnSpan = 'full';

    protected function getColumns(): int|array|null
    {
        return ['default' => 1, 'md' => 2, 'xl' => 4];
    }

    protected function getStats(): array
    {
        $pct = fn (int $part, int $whole): string => $whole > 0 ? round($part / $whole * 100, 1).'%' : '0%';

        // ---- Lead baru dalam periode + perbandingan dengan periode sebelumnya
        $newLeads = $this->leadQuery()->count();
        $leadStat = Stat::make('Lead baru', number_format($newLeads, 0, ',', '.'))
            ->icon(Heroicon::OutlinedUserPlus)
            ->chart($this->sparkline());

        if ($days = $this->periodDays()) {
            $previous = $this->leadQuery(false)
                ->whereBetween('created_at', [now()->subDays($days * 2 - 1)->startOfDay(), $this->periodStart()])
                ->count();
            $change = $previous > 0 ? round(($newLeads - $previous) / $previous * 100) : ($newLeads > 0 ? 100 : 0);
            $up = $newLeads >= $previous;

            $leadStat
                ->description(($up ? '+' : '').$change.'% dibanding periode sebelumnya')
                ->descriptionIcon($up ? Heroicon::ArrowTrendingUp : Heroicon::ArrowTrendingDown)
                ->color($up ? 'success' : 'danger');
        } else {
            $leadStat->description('Total sejak awal')->color('primary');
        }

        // ---- Kehadiran acara (lead sesuai filter, tanpa batas periode)
        $leadIds = $this->leadQuery(false)->select('id');
        $invited = EventInvitation::query()->whereIn('lead_id', $leadIds)->distinct()->count('lead_id');
        $attended = EventInvitation::query()->whereIn('lead_id', $leadIds)->where('status', 'hadir')->distinct()->count('lead_id');

        // ---- Konversi ke pendaftaran
        $totalLeads = $this->leadQuery(false)->count();
        $registered = $this->leadQuery(false)->whereIn('status', ['daftar_pmb', 'diterima'])->count();

        // ---- WhatsApp
        $messages = ScheduledMessage::query()->whereIn('lead_id', $leadIds);
        $sent = (clone $messages)->whereIn('status', ['sent', 'delivered', 'read'])->count();
        $read = (clone $messages)->where('status', 'read')->count();
        $pending = (clone $messages)->where('status', 'pending')->count();

        return [
            $leadStat,
            Stat::make('Hadir acara', number_format($attended, 0, ',', '.'))
                ->icon(Heroicon::OutlinedCalendarDays)
                ->description($pct($attended, $invited).' dari '.$invited.' lead yang diundang')
                ->color('info'),
            Stat::make('Daftar PMB', number_format($registered, 0, ',', '.'))
                ->icon(Heroicon::OutlinedAcademicCap)
                ->description('Konversi '.$pct($registered, $totalLeads).' dari '.$totalLeads.' lead')
                ->descriptionIcon(Heroicon::OutlinedCheckBadge)
                ->color('success'),
            Stat::make('WhatsApp dibaca', $pct($read, $sent))
                ->icon(Heroicon::OutlinedChatBubbleLeftRight)
                ->description($sent.' terkirim · '.$pending.' menunggu')
                ->color('warning'),
        ];
    }

    /** Grafik mini: lead per hari, maksimal 30 titik terakhir dalam periode. */
    protected function sparkline(): array
    {
        $days = min($this->periodDays() ?? 30, 30);
        $start = now()->subDays($days - 1)->startOfDay();

        $counts = $this->leadQuery(false)
            ->where('created_at', '>=', $start)
            ->pluck('created_at')
            ->countBy(fn ($date) => $date->toDateString());

        return collect(range($days - 1, 0))
            ->map(fn ($i) => (int) ($counts[now()->subDays($i)->toDateString()] ?? 0))
            ->all();
    }
}
