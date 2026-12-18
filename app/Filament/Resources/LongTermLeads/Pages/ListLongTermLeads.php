<?php

namespace App\Filament\Resources\LongTermLeads\Pages;

use App\Filament\Resources\Leads\Pages\ListLeads;
use App\Filament\Resources\LongTermLeads\LongTermLeadResource;
use App\Models\Lead;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Daftar lead segmen D: tab status, filter, pencarian, dan Export CSV sama seperti Leads.
 */
class ListLongTermLeads extends ListLeads
{
    protected static string $resource = LongTermLeadResource::class;

    public function getSubheading(): string|Htmlable|null
    {
        return 'Orang tua yang belum memilih Open House maupun KK Fair. Mereka tidak menerima undangan acara, '
            .'jadi hubungi secara personal. Begitu minat acara dicentang di halaman lead, mereka otomatis pindah segmen.';
    }

    protected function getHeaderActions(): array
    {
        // Hanya Export CSV; tambah lead dilakukan dari menu Leads.
        return array_values(array_filter(
            parent::getHeaderActions(),
            fn ($action) => $action->getName() === 'exportCsv',
        ));
    }

    protected function tabCountQuery(): Builder
    {
        return Lead::query()->inSegment('D');
    }
}
