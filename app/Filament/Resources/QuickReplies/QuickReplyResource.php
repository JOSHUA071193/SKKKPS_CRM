<?php

namespace App\Filament\Resources\QuickReplies;

use App\Filament\Resources\QuickReplies\Pages\ManageQuickReplies;
use App\Models\QuickReply;
use BackedEnum;
use Closure;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Balasan cepat untuk percakapan WhatsApp (tahap Admission Follow-up).
 * Admin bebas menambah sendiri: teks bebas tidak perlu persetujuan Meta,
 * tetapi hanya bisa dikirim dalam 24 jam sejak pesan terakhir orang tua.
 */
class QuickReplyResource extends Resource
{
    protected static ?string $model = QuickReply::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleBottomCenterText;

    protected static string|UnitEnum|null $navigationGroup = 'WhatsApp';

    protected static ?string $navigationLabel = 'Balasan cepat';

    protected static ?string $modelLabel = 'balasan cepat';

    protected static ?string $pluralModelLabel = 'balasan cepat';

    protected static ?int $navigationSort = 3;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                TextInput::make('title')
                    ->label('Judul')
                    ->helperText('Tampil di pilihan saat membalas, mis. "Syarat pendaftaran".')
                    ->required()
                    ->maxLength(80),
                TextInput::make('keyword')
                    ->label('Kata kunci')
                    ->helperText('Opsional. Jika orang tua mengetik kata ini (mis. SYARAT), balasan dikirim otomatis.')
                    ->maxLength(30)
                    ->dehydrateStateUsing(fn (?string $state) => filled($state) ? QuickReply::normalizeKeyword($state) : null)
                    ->unique(ignoreRecord: true)
                    ->rule(fn () => function (string $attribute, mixed $value, Closure $fail) {
                        $reserved = [
                            ...config('crm.whatsapp.opt_out_keywords'),
                            ...config('crm.whatsapp.confirm_keywords'),
                            ...config('crm.whatsapp.menu_keywords'),
                        ];

                        if (in_array(QuickReply::normalizeKeyword((string) $value), $reserved, true)) {
                            $fail('Kata ini sudah dipakai sistem ('.implode(', ', $reserved).').');
                        }
                    }),
                Select::make('set_status')
                    ->label('Naikkan status lead ke')
                    ->options(collect(config('crm.lead_statuses'))->except(['baru', 'tidak_berminat']))
                    ->placeholder('Tidak mengubah status')
                    ->helperText('Opsional. Status hanya naik, tidak pernah turun.'),
                Textarea::make('body')
                    ->label('Isi balasan')
                    ->rows(8)
                    ->required()
                    ->maxLength(1000)
                    ->helperText('Isian otomatis: '.QuickReply::placeholderHelp().'.')
                    ->columnSpanFull(),
                Section::make('Menu tombol pilihan')
                    ->description('Saat orang tua mengirim pesan, CRM membalas dengan menu berisi balasan cepat + "Chat dengan admin". Balasan yang masih berisi [ … ] tidak tampil di menu.')
                    ->columns(2)
                    ->columnSpanFull()
                    ->schema([
                        Toggle::make('show_in_menu')
                            ->label('Tampilkan di menu')
                            ->default(true)
                            ->live()
                            ->columnSpanFull(),
                        TextInput::make('menu_label')
                            ->label('Teks pilihan')
                            ->helperText('Maks. 24 karakter. Kosong = memakai judul.')
                            ->maxLength(24)
                            ->visible(fn (Get $get) => $get('show_in_menu')),
                        TextInput::make('menu_description')
                            ->label('Keterangan pilihan')
                            ->helperText('Maks. 72 karakter, tampil di bawah teks pilihan.')
                            ->maxLength(72)
                            ->visible(fn (Get $get) => $get('show_in_menu')),
                    ]),
                TextInput::make('sort')
                    ->label('Urutan')
                    ->numeric()
                    ->minValue(0)
                    ->default(0),
                Toggle::make('is_active')
                    ->label('Aktif')
                    ->default(true)
                    ->inline(false),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('sort')
            ->reorderable('sort')
            ->paginated(false)
            ->columns([
                TextColumn::make('title')->label('Judul')->weight('medium')->searchable(),
                TextColumn::make('keyword')->label('Kata kunci')->badge()->color('gray')->placeholder('-'),
                TextColumn::make('body')
                    ->label('Isi')
                    ->limit(90)
                    ->wrap()
                    ->description(fn (QuickReply $record) => $record->isIncomplete() ? '⚠ Belum lengkap: ganti bagian [ … ] dengan informasi sebenarnya.' : null),
                IconColumn::make('show_in_menu')->label('Di menu')->boolean(),
                TextColumn::make('set_status')
                    ->label('Naikkan status')
                    ->badge()
                    ->formatStateUsing(fn (?string $state) => config('crm.lead_statuses')[$state] ?? $state)
                    ->placeholder('-'),
                ToggleColumn::make('is_active')->label('Aktif'),
            ])
            ->headerActions([
                CreateAction::make()->label('Tambah balasan cepat'),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageQuickReplies::route('/'),
        ];
    }
}
