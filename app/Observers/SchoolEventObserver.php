<?php

namespace App\Observers;

use App\Models\SchoolEvent;
use App\Services\NurtureScheduler;

class SchoolEventObserver
{
    public function updated(SchoolEvent $event): void
    {
        if ($event->wasChanged('starts_at')) {
            app(NurtureScheduler::class)->rescheduleEvent($event);
        }
    }
}
