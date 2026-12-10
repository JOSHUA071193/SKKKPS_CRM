<?php

namespace App\Filament\Resources\Leads\Pages;

use App\Filament\Resources\Leads\LeadResource;
use App\Services\NurtureScheduler;
use Filament\Resources\Pages\CreateRecord;

class CreateLead extends CreateRecord
{
    protected static string $resource = LeadResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        if (! empty($data['consent_whatsapp'])) {
            $data['consent_at'] = now();
        }

        return $data;
    }

    /** Lead yang diinput manual (mis. walk-in) juga masuk alur WhatsApp. */
    protected function afterCreate(): void
    {
        app(NurtureScheduler::class)->scheduleForNewLead($this->record);
    }
}
