<?php

namespace App\Providers;

use App\Services\WhatsAppSettings;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Satu instance per request, supaya tabel settings cukup dibaca sekali.
        $this->app->scoped(WhatsAppSettings::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Picker tanggal Filament (bukan bawaan browser), supaya formatnya selalu Indonesia:
        // tanggal/bulan/tahun dan jam 24 jam, apa pun bahasa browser pengguna.
        DateTimePicker::configureUsing(fn (DateTimePicker $picker) => $picker
            ->native(false)
            ->displayFormat('d/m/Y H:i')
            ->seconds(false)
            ->firstDayOfWeek(1));

        DatePicker::configureUsing(fn (DatePicker $picker) => $picker
            ->native(false)
            ->displayFormat('d/m/Y')
            ->firstDayOfWeek(1));
    }
}
