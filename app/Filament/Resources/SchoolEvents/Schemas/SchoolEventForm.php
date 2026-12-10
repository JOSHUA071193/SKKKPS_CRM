<?php

namespace App\Filament\Resources\SchoolEvents\Schemas;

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
                        DateTimePicker::make('starts_at')
                            ->label('Tanggal & jam mulai')
                            ->seconds(false)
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
}
