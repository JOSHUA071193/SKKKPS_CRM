<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Lead nurturing WhatsApp: cek antrian setiap 5 menit.
// Di cPanel cukup satu cron: * * * * * php /path/ke/artisan schedule:run
Schedule::command('crm:send-due-messages')
    ->everyFiveMinutes()
    ->withoutOverlapping();
