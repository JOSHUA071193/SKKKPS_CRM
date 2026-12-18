<?php

namespace App\Filament\Resources\SchoolEvents\Schemas;

use App\Models\Lead;
use App\Models\SchoolEvent;
use App\Support\SchoolYear;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class SchoolEventForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Detail acara')
                    ->description('Isi setelah jadwal final. Undangan WhatsApp dikirim lewat tombol "Kirim undangan" di daftar acara.')
                    ->columnSpanFull()
                    ->columns(2)
                    ->schema([
                        TextInput::make('name')
                            ->label('Nama acara')
                            ->placeholder('Open House SKKKPS 2027')
                            ->required()
                            ->maxLength(150),
                        Select::make('type')
                            ->label('Jenis')
                            ->options(config('crm.event_types'))
                            ->required()
                            ->helperText('Open House → diundang lead yang minat Open House; KK Fair → yang minat KK Fair; Lainnya → semua lead.'),
                        Select::make('school_year')
                            ->label('Untuk PMB tahun ajaran')
                            ->options(fn (?SchoolEvent $record) => self::schoolYearOptions($record))
                            ->default(fn () => array_key_first(SchoolYear::options()))
                            ->placeholder('Semua tahun ajaran')
                            ->helperText('Hanya lead dengan tahun ajaran ini yang diundang. Kosongkan untuk mengundang semua tahun ajaran.'),
                        DateTimePicker::make('starts_at')
                            ->label('Tanggal & jam mulai')
                            ->helperText('Format 24 jam, mis. 09:00 atau 14:30 (WIB).')
                            ->required(),
                        Select::make('level')
                            ->label('Khusus jenjang')
                            ->options(config('crm.levels'))
                            ->placeholder('Semua jenjang'),
                        TextInput::make('location')
                            ->label('Lokasi')
                            ->maxLength(200),
                        TextInput::make('maps_url')
                            ->label('Link Google Maps')
                            ->url()
                            ->maxLength(255),
                        Textarea::make('description')
                            ->label('Agenda / keterangan')
                            ->rows(4)
                            ->columnSpanFull(),
                    ]),
            ]);
    }

    /**
     * Tahun ajaran PMB yang sedang dibuka + yang sudah dipilih lead + nilai acara ini
     * (supaya acara lama tetap bisa diedit walau tahunnya sudah lewat).
     *
     * @return array<string, string>
     */
    private static function schoolYearOptions(?SchoolEvent $record): array
    {
        $years = SchoolYear::options()
            + Lead::query()->whereNotNull('school_year')->distinct()->pluck('school_year', 'school_year')->all();

        if ($record?->school_year) {
            $years[$record->school_year] = $record->school_year;
        }

        ksort($years);

        return $years;
    }
}
