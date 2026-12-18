<?php

namespace App\Filament\Resources\Leads\Pages;

use App\Filament\Resources\Leads\LeadResource;
use App\Models\Lead;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ListLeads extends ListRecords
{
    protected static string $resource = LeadResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('exportCsv')
                ->label('Export CSV')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->color('gray')
                ->action(fn () => $this->exportCsv()),
            CreateAction::make()->label('Tambah lead'),
        ];
    }

    public function getTabs(): array
    {
        $tabs = ['semua' => Tab::make('Semua')];

        foreach (config('crm.lead_statuses') as $code => $label) {
            $tabs[$code] = Tab::make($label)
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', $code))
                ->badge(fn () => $this->tabCountQuery()->where('status', $code)->count() ?: null);
        }

        return $tabs;
    }

    /** Dasar hitungan badge tab (ditimpa halaman lead segmen D). */
    protected function tabCountQuery(): Builder
    {
        return Lead::query();
    }

    /**
     * Export sesuai filter, pencarian, dan tab yang sedang aktif.
     * CSV (pemisah ;) langsung terbuka rapi di Excel versi Indonesia.
     */
    protected function exportCsv(): StreamedResponse
    {
        $query = $this->getFilteredSortedTableQuery() ?? Lead::query();
        $filename = 'leads-skkkps-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // BOM agar Excel membaca UTF-8

            fputcsv($out, [
                'ID', 'Tanggal masuk', 'Nama orang tua', 'WhatsApp', 'Jenjang', 'Tahun ajaran',
                'Asal sekolah', 'Minat Open House', 'Minat KK Fair', 'Tahu SKKKPS dari', 'Sumber link', 'UTM source', 'UTM campaign',
                'Status', 'Setuju WA', 'STOP', 'Terakhir dihubungi', 'Catatan admin',
            ], ';');

            $query->chunk(500, function ($leads) use ($out) {
                foreach ($leads as $lead) {
                    fputcsv($out, [
                        $lead->id,
                        $lead->created_at?->format('Y-m-d H:i'),
                        $lead->parent_name,
                        $lead->whatsapp,
                        $lead->levelsLabel(', '),
                        $lead->school_year,
                        $lead->current_school,
                        $lead->interest_open_house ? 'Ya' : 'Tidak',
                        $lead->interest_kk_fair ? 'Ya' : 'Tidak',
                        $lead->heardFromLabel('; '),
                        $lead->sourceLabel(),
                        $lead->utm_source,
                        $lead->utm_campaign,
                        $lead->statusLabel(),
                        $lead->consent_whatsapp ? 'Ya' : 'Tidak',
                        $lead->opted_out_at ? 'Ya' : 'Tidak',
                        $lead->last_contacted_at?->format('Y-m-d H:i'),
                        $lead->admin_notes,
                    ], ';');
                }
            });

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
