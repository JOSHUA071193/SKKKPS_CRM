<?php

namespace App\Filament\Resources\MessageTemplates\Schemas;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class MessageTemplateForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make()
                    ->columnSpanFull()
                    ->columns(2)
                    ->schema([
                        TextInput::make('name')
                            ->label('Tahapan')
                            ->disabled(),
                        TextInput::make('wa_template_name')
                            ->label('Nama template di Meta')
                            ->helperText('Harus sama persis dengan nama template yang sudah disetujui di WhatsApp Manager.')
                            ->required()
                            ->maxLength(100),
                        Select::make('category')
                            ->label('Kategori Meta')
                            ->options(['utility' => 'Utility', 'marketing' => 'Marketing'])
                            ->required(),
                        TextInput::make('language')
                            ->label('Kode bahasa')
                            ->default('id')
                            ->required(),
                        Textarea::make('body_example')
                            ->label('Isi template (salin ke Meta saat membuat template)')
                            ->rows(8)
                            ->required()
                            ->columnSpanFull(),
                        TextInput::make('parameters_hint')
                            ->label('Variabel yang diisi otomatis')
                            ->disabled()
                            ->columnSpanFull(),
                        Toggle::make('is_active')
                            ->label('Aktif')
                            ->helperText('Jika nonaktif, pesan tahapan ini dilewati.'),
                    ]),
            ]);
    }
}
