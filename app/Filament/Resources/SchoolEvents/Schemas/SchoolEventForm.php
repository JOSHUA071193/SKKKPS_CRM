<?php

namespace App\Filament\Resources\SchoolEvents\Schemas;

use App\Models\Lead;
use App\Models\SchoolEvent;
use App\Support\SchoolYear;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\HtmlString;

class SchoolEventForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                // Panduan singkat untuk admin: satu acara = satu jenjang, dan apa yang terkirim ke orang tua.
                Section::make('Panduan mengisi acara')
                    ->icon(Heroicon::OutlinedLightBulb)
                    ->collapsible()
                    ->collapsed(fn (string $operation) => $operation === 'edit')
                    ->columnSpanFull()
                    ->schema([
                        Html::make(new HtmlString(view('filament.events.form-guide')->render())),
                    ]),

                Section::make('Detail acara')
                    ->description('Isi setelah jadwal final. Undangan WhatsApp dikirim lewat tombol "Kirim undangan" di daftar acara.')
                    ->columnSpanFull()
                    ->columns(2)
                    ->schema([
                        TextInput::make('name')
                            ->label('Nama acara')
                            ->placeholder('Open House SD-1')
                            ->helperText('Tertulis di pesan WhatsApp. Sebutkan jenjangnya, supaya orang tua dengan dua anak tahu undangan ini untuk jenjang mana.')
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
                            ->helperText('Format 24 jam, mis. 09:00 atau 14:30 (WIB). Tertulis di pesan WhatsApp.')
                            ->required(),
                        Select::make('level')
                            ->label('Jenjang')
                            ->options(config('crm.levels'))
                            ->placeholder('Semua jenjang')
                            ->helperText('Satu acara untuk satu jenjang (gedung & jam tiap jenjang berbeda). '
                                .'Kosongkan hanya untuk acara bersama semua jenjang, mis. KK Fair.'),
                        TextInput::make('location')
                            ->label('Lokasi')
                            ->placeholder('Aula Gedung SD, Lt. 2')
                            ->helperText('Tertulis di pesan WhatsApp. Tulis gedung jenjangnya, mis. Gedung SD. Kosong = nama sekolah.')
                            ->maxLength(200),
                        TextInput::make('maps_url')
                            ->label('Link Google Maps')
                            ->helperText('Catatan tim; tidak ikut terkirim di pesan WhatsApp.')
                            ->url()
                            ->maxLength(255),
                        Textarea::make('description')
                            ->label('Agenda / keterangan')
                            ->placeholder("09:00 Registrasi\n09:30 Sambutan kepala sekolah\n10:00 Tur kelas & sesi tanya jawab")
                            ->helperText('Catatan tim (susunan acara, PIC, kebutuhan). Tidak ikut terkirim di pesan WhatsApp.')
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
