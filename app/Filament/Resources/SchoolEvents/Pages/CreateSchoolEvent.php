<?php

namespace App\Filament\Resources\SchoolEvents\Pages;

use App\Filament\Resources\SchoolEvents\Pages\Concerns\WarnsAboutSimilarEvents;
use App\Filament\Resources\SchoolEvents\SchoolEventResource;
use Filament\Resources\Pages\CreateRecord;

class CreateSchoolEvent extends CreateRecord
{
    use WarnsAboutSimilarEvents;

    protected static string $resource = SchoolEventResource::class;

    protected function afterCreate(): void
    {
        $this->warnAboutSimilarEvents($this->record);
    }
}
