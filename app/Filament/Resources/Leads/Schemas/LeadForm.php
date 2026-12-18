<?php

namespace App\Filament\Resources\Leads\Schemas;

use App\Support\Phone;
use App\Support\SchoolYear;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Support\Colors\Color;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

class LeadForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Data lead')
                    ->columnSpanFull()
                    ->columns(2)
                    ->schema([
                        TextInput::make('parent_name')
                            ->label('Nama orang tua / wali')
                            ->required()
                            ->maxLength(120),
                        TextInput::make('whatsapp')
                            ->label('No. WhatsApp')
                            ->prefix('+62')
                            ->placeholder('812 3456 7890')
                            ->helperText('Disimpan sebagai 62xxx.')
                            ->required()
                            ->maxLength(20)
                            // Tampilkan tanpa 62 karena prefix +62 sudah tertulis
                            ->formatStateUsing(fn (?string $state) => $state ? preg_replace('/^62/', '', $state) : $state)
                            ->dehydrateStateUsing(fn (?string $state) => Phone::normalize($state)),
                        Select::make('levels')
                            ->label('Jenjang')
                            ->options(config('crm.levels'))
                            ->multiple()
                            ->required(),
                        Select::make('school_year')
                            ->label('Tahun ajaran')
                            ->options(fn (?string $state) => SchoolYear::options() + ($state ? [$state => $state] : []))
                            ->required(),
                        TextInput::make('current_school')
                            ->label('Asal sekolah')
                            ->maxLength(150)
                            ->columnSpanFull(),

                        // Dua minat acara dalam satu kotak + segmen yang dihasilkan (A–D),
                        // supaya jelas keduanya menentukan undangan acara.
                        Fieldset::make('Minat acara · menentukan undangan')
                            ->columnSpanFull()
                            ->columns(['default' => 1, 'md' => 3])
                            ->schema([
                                Toggle::make('interest_open_house')
                                    ->label('Open House')
                                    ->live(),
                                Toggle::make('interest_kk_fair')
                                    ->label('KK Fair')
                                    ->live(),
                                Text::make(fn (Get $get) => self::segmentSummary($get))
                                    ->badge()
                                    ->color(fn (Get $get) => Color::hex(
                                        config('crm.segment_colors')[self::segmentOf($get)] ?? '#9aa5b1',
                                    )),
                            ]),

                        CheckboxList::make('heard_from')
                            ->label('Tahu SKKKPS dari')
                            ->options(fn () => collect(config('crm.heard_from_options'))->map(fn ($o) => $o['label'])->all())
                            ->descriptions(fn () => collect(config('crm.heard_from_options'))->map(fn ($o) => $o['desc'] ?? '')->filter()->all())
                            ->columns(2)
                            ->live()
                            ->columnSpanFull(),
                        TextInput::make('heard_from_other')
                            ->label('Keterangan "Lainnya"')
                            ->maxLength(150)
                            ->visible(fn (Get $get) => in_array('lainnya', (array) $get('heard_from'), true))
                            ->required(fn (Get $get) => in_array('lainnya', (array) $get('heard_from'), true))
                            ->columnSpanFull(),
                    ]),

                Section::make('Status CRM')
                    ->columnSpanFull()
                    ->columns(2)
                    ->schema([
                        Select::make('status')
                            ->options(config('crm.lead_statuses'))
                            ->default('baru')
                            ->required(),
                        Select::make('source')
                            ->label('Sumber kampanye (link)')
                            ->options(config('crm.sources')),
                        Toggle::make('consent_whatsapp')
                            ->label('Setuju dihubungi via WhatsApp')
                            ->default(true),
                        DateTimePicker::make('opted_out_at')
                            ->label('Berhenti menerima pesan (STOP) sejak')
                            ->seconds(false),
                        DateTimePicker::make('privacy_accepted_at')
                            ->label('Setuju kebijakan privasi')
                            ->seconds(false)
                            ->disabled(),
                        DateTimePicker::make('last_contacted_at')
                            ->label('Terakhir dihubungi')
                            ->seconds(false),
                        Textarea::make('admin_notes')
                            ->label('Catatan tim PMB')
                            ->columnSpanFull()
                            ->rows(3),
                    ]),

                Section::make('Atribusi kampanye')
                    ->columnSpanFull()
                    ->columns(3)
                    ->collapsed()
                    ->schema([
                        TextInput::make('utm_source')->disabled(),
                        TextInput::make('utm_medium')->disabled(),
                        TextInput::make('utm_campaign')->disabled(),
                        TextInput::make('referrer')->disabled()->columnSpanFull(),
                    ]),
            ]);
    }

    /** Segmen A–D dari isian toggle saat ini (sama dengan Lead::segment()). */
    private static function segmentOf(Get $get): string
    {
        $openHouse = (bool) $get('interest_open_house');
        $kkFair = (bool) $get('interest_kk_fair');

        return match (true) {
            $openHouse && $kkFair => 'A',
            $openHouse => 'B',
            $kkFair => 'C',
            default => 'D',
        };
    }

    /** Contoh: "Segmen B · Diundang ke Open House" */
    private static function segmentSummary(Get $get): string
    {
        $segment = self::segmentOf($get);

        return "Segmen {$segment} · ".(config('crm.segment_hints')[$segment] ?? '');
    }
}
