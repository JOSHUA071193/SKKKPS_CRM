<?php

namespace App\Filament\Pages;

use App\Filament\Resources\ScheduledMessages\ScheduledMessageResource;
use App\Filament\Support\WhatsAppReplyForm;
use App\Models\Lead;
use App\Models\MessageTemplate;
use App\Models\ScheduledMessage;
use App\Models\WhatsappEvent;
use App\Services\TemplateParameters;
use App\Services\WhatsAppClient;
use App\Services\WhatsAppConversation;
use App\Services\WhatsAppSettings;
use App\Support\Phone;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use UnitEnum;

/**
 * Pusat kontrol WhatsApp: status koneksi, mode simulasi/live, kredensial,
 * tes kirim, serta riwayat tes & pesan masuk.
 */
class WhatsAppConnection extends Page implements HasTable
{
    use InteractsWithTable;

    protected const CACHE_KEY = 'crm.whatsapp.connection';

    protected const EVENT_STATUSES = [
        'sent' => 'Terkirim',
        'delivered' => 'Diterima',
        'read' => 'Dibaca',
        'failed' => 'Gagal',
        'simulated' => 'Simulasi',
    ];

    protected static ?string $slug = 'whatsapp';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSignal;

    protected static string|UnitEnum|null $navigationGroup = 'WhatsApp';

    protected static ?string $navigationLabel = 'Koneksi WhatsApp';

    protected static ?string $title = 'Koneksi WhatsApp';

    protected static ?int $navigationSort = 0;

    public static function getNavigationBadge(): ?string
    {
        return static::settings()->isLive() ? 'Live' : 'Simulasi';
    }

    public static function getNavigationBadgeColor(): string|array|null
    {
        return static::settings()->isLive() ? 'success' : 'gray';
    }

    protected static function settings(): WhatsAppSettings
    {
        return app(WhatsAppSettings::class);
    }

    protected function getHeaderActions(): array
    {
        return [
            $this->testSendAction(),
            $this->toggleModeAction(),
            ActionGroup::make([
                Action::make('checkConnection')
                    ->label('Cek koneksi')
                    ->icon(Heroicon::OutlinedArrowPath)
                    ->action(fn () => $this->notifyConnection($this->refreshConnection())),
                $this->credentialsAction(),
                $this->autoReplyAction(),
            ])
                ->label('Pengaturan')
                ->icon(Heroicon::OutlinedCog6Tooth)
                ->color('gray')
                ->button(),
        ];
    }

    protected function testSendAction(): Action
    {
        return Action::make('testSend')
            ->label('Tes kirim')
            ->icon(Heroicon::OutlinedPaperAirplane)
            ->color('success')
            ->modalHeading('Tes kirim WhatsApp')
            ->modalDescription('Pesan ini benar-benar dikirim ke nomor di bawah, walaupun mode simulasi sedang aktif.')
            ->modalSubmitActionLabel('Kirim tes')
            ->disabled(fn () => ! static::settings()->isConfigured())
            ->tooltip(fn () => static::settings()->isConfigured() ? null : 'Isi kredensial dulu di menu Pengaturan.')
            ->schema([
                TextInput::make('to')
                    ->label('Nomor tujuan')
                    ->placeholder('0812xxxxxxx')
                    ->tel()
                    ->required()
                    ->helperText('Dengan nomor tes Meta, nomor ini harus sudah didaftarkan di API Setup → To.')
                    ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                        $number = Phone::normalize((string) $value);

                        if (! Phone::isValidIndonesianMobile($number)) {
                            $fail('Nomor HP tidak valid. Contoh: 0812xxxxxxx.');
                        } elseif (Lead::query()->where('whatsapp', $number)->whereNotNull('opted_out_at')->exists()) {
                            $fail('Nomor ini sudah meminta berhenti (STOP), jadi tidak boleh dikirimi pesan.');
                        }
                    }),
                Select::make('message')
                    ->label('Pesan')
                    ->options(fn () => [
                        'hello_world' => 'hello_world (bawaan Meta, untuk tes pertama)',
                        ...MessageTemplate::query()->orderBy('id')->get()->mapWithKeys(fn (MessageTemplate $t) => [
                            'template:'.$t->key => $t->name.' ('.$t->wa_template_name.')',
                        ])->all(),
                        'text' => 'Teks bebas',
                    ])
                    ->default('hello_world')
                    ->selectablePlaceholder(false)
                    ->required()
                    ->live()
                    ->helperText(fn (Get $get) => match ($get('message')) {
                        'hello_world' => 'Hanya bisa dikirim dari nomor tes Meta.',
                        'text' => 'Hanya sampai jika nomor tujuan mengirim pesan ke nomor sekolah dalam 24 jam terakhir.',
                        default => 'Template harus sudah disetujui Meta. Variabelnya diisi data contoh.',
                    }),
                Textarea::make('text')
                    ->label('Isi pesan')
                    ->rows(4)
                    ->maxLength(1000)
                    ->required()
                    ->visible(fn (Get $get) => $get('message') === 'text'),
            ])
            ->action(function (array $data) {
                $to = Phone::normalize($data['to']);
                $client = app(WhatsAppClient::class);

                if ($data['message'] === 'text') {
                    $this->sendAndLog($to, 'text', $data['text'], fn () => $client->sendText($to, $data['text']));

                    return;
                }

                if ($data['message'] === 'hello_world') {
                    $this->sendAndLog($to, 'template', 'Template hello_world', fn () => $client->sendTemplate($to, 'hello_world', 'en_US'));

                    return;
                }

                $template = MessageTemplate::query()->where('key', Str::after($data['message'], 'template:'))->firstOrFail();
                $parameters = TemplateParameters::sample($template->key);
                $placeholders = array_map(fn (int $i) => '{{'.($i + 1).'}}', array_keys($parameters));

                $this->sendAndLog(
                    $to,
                    'template',
                    str_replace($placeholders, $parameters, $template->body_example),
                    fn () => $client->sendTemplate($to, $template->wa_template_name, $template->language, $parameters),
                );
            });
    }

    protected function toggleModeAction(): Action
    {
        $isLive = fn (): bool => static::settings()->isLive();

        return Action::make('toggleMode')
            ->label(fn () => $isLive() ? 'Kembali ke simulasi' : 'Aktifkan mode live')
            ->icon(fn () => $isLive() ? Heroicon::OutlinedPause : Heroicon::OutlinedPlay)
            ->color(fn () => $isLive() ? 'danger' : 'warning')
            ->requiresConfirmation()
            ->modalHeading(fn () => $isLive() ? 'Kembali ke mode simulasi?' : 'Aktifkan mode live?')
            ->modalDescription(fn () => $isLive()
                ? 'Pesan ke lead berhenti dikirim dan hanya dicatat sebagai simulasi. Pesan yang jatuh tempo selama simulasi tidak dikirim otomatis nanti.'
                : 'Pesan otomatis akan benar-benar dikirim ke WhatsApp orang tua. Saat ini ada '
                    .$this->duePendingCount().' pesan yang sudah jatuh tempo dan ikut terkirim saat antrian diproses. '
                    .'Batalkan dulu di Antrian pesan bila tidak diinginkan.')
            ->action(function () use ($isLive) {
                if ($isLive()) {
                    static::settings()->save(['dry_run' => true]);
                    Notification::make()->title('Mode simulasi aktif')->success()->send();

                    return;
                }

                // Jangan aktifkan live dengan token mati: semua pesan akan gagal.
                $connection = $this->refreshConnection();

                if (! $connection['ok']) {
                    $this->notifyConnection($connection);

                    return;
                }

                static::settings()->save(['dry_run' => false]);
                Notification::make()->title('Mode live aktif')->body('Pesan ke lead sekarang benar-benar dikirim.')->success()->send();
            });
    }

    protected function autoReplyAction(): Action
    {
        return Action::make('autoReply')
            ->label('Balasan otomatis')
            ->icon(Heroicon::OutlinedSparkles)
            ->modalHeading('Balasan otomatis')
            ->modalDescription('Membalas orang tua yang mengirim pesan lebih dulu: menu tombol pilihan, balasan cepat sesuai kata kunci, dan konfirmasi HADIR. Tetap aktif walaupun mode simulasi, karena hanya membalas (gratis, tanpa template).')
            ->modalSubmitActionLabel('Simpan')
            ->fillForm(fn () => [
                'auto_reply' => filter_var(static::settings()->get('auto_reply'), FILTER_VALIDATE_BOOLEAN),
                'service_hours' => static::settings()->get('service_hours'),
            ])
            ->schema([
                Toggle::make('auto_reply')->label('Aktifkan balasan otomatis'),
                TextInput::make('service_hours')
                    ->label('Jam layanan Tim PMB')
                    ->helperText('Ditampilkan saat orang tua memilih "Chat dengan admin" dan di isian {jam_layanan}.')
                    ->required()
                    ->maxLength(80),
            ])
            ->action(function (array $data) {
                static::settings()->save(['auto_reply' => (bool) $data['auto_reply'], 'service_hours' => $data['service_hours']]);
                Notification::make()->title($data['auto_reply'] ? 'Balasan otomatis aktif' : 'Balasan otomatis nonaktif')->success()->send();
            });
    }

    protected function credentialsAction(): Action
    {
        return Action::make('credentials')
            ->label('Kredensial')
            ->icon(Heroicon::OutlinedKey)
            ->modalHeading('Kredensial WhatsApp Cloud API')
            ->modalDescription('Dari Meta App Dashboard → WhatsApp → API Setup. Token dan app secret disimpan terenkripsi dan tidak ditampilkan lagi.')
            ->modalSubmitActionLabel('Simpan & cek koneksi')
            ->fillForm(fn () => ['phone_number_id' => static::settings()->get('phone_number_id')])
            ->schema([
                TextInput::make('phone_number_id')
                    ->label('Phone Number ID')
                    ->helperText('Deretan angka di bawah nomor pengirim, bukan nomor teleponnya.')
                    ->rule('regex:/^\d+$/')
                    ->maxLength(30)
                    ->required()
                    ->hidden(fn (Get $get) => $get('use_env')),
                Textarea::make('access_token')
                    ->label('Access token')
                    ->rows(3)
                    ->placeholder(fn () => filled(static::settings()->get('access_token')) ? 'Sudah terisi. Kosongkan bila tidak diganti.' : null)
                    ->rule('regex:/^\s*\S+\s*$/')
                    ->hidden(fn (Get $get) => $get('use_env')),
                TextInput::make('app_secret')
                    ->label('App secret')
                    ->password()
                    ->autocomplete('new-password')
                    ->placeholder(fn () => filled(static::settings()->get('app_secret')) ? 'Sudah terisi. Kosongkan bila tidak diganti.' : null)
                    ->helperText('App settings → Basic. Dipakai untuk memastikan webhook memang datang dari Meta.')
                    ->hidden(fn (Get $get) => $get('use_env')),
                Toggle::make('use_env')
                    ->label('Hapus kredensial di sini dan pakai yang ada di .env')
                    ->live(),
            ])
            ->action(function (array $data) {
                if ($data['use_env'] ?? false) {
                    static::settings()->forgetCredentials();
                } else {
                    static::settings()->save(array_filter([
                        'phone_number_id' => $data['phone_number_id'] ?? null,
                        'access_token' => $data['access_token'] ?? null,
                        'app_secret' => $data['app_secret'] ?? null,
                    ], fn ($value) => filled($value)));
                }

                $this->notifyConnection($this->refreshConnection());
            });
    }

    public function content(Schema $schema): Schema
    {
        $isLive = fn (): bool => static::settings()->isLive();
        $hasSecret = fn (): bool => filled(static::settings()->get('app_secret'));

        return $schema->components([
            Section::make('Status')
                ->columns(['default' => 1, 'md' => 2, 'xl' => 5])
                ->schema([
                    TextEntry::make('mode')
                        ->label('Mode pesan ke lead')
                        ->state(fn () => $isLive() ? 'Live' : 'Simulasi')
                        ->badge()
                        ->color(fn () => $isLive() ? 'success' : 'gray')
                        ->helperText(fn () => $isLive()
                            ? 'Pesan benar-benar dikirim.'
                            : 'Pesan hanya dicatat. Tes kirim tetap terkirim.'),
                    TextEntry::make('connection')
                        ->label('Koneksi Meta')
                        ->state(fn () => match ($this->connection()['ok'] ?? null) {
                            true => 'Terhubung',
                            false => 'Bermasalah',
                            null => 'Belum dicek',
                        })
                        ->badge()
                        ->color(fn () => match ($this->connection()['ok'] ?? null) {
                            true => 'success',
                            false => 'danger',
                            null => 'gray',
                        })
                        ->helperText(fn () => $this->connectionNote()),
                    TextEntry::make('autoReplyStatus')
                        ->label('Balasan otomatis')
                        ->state(fn () => static::settings()->isAutoReply() ? 'Aktif' : 'Nonaktif')
                        ->badge()
                        ->color(fn () => static::settings()->isAutoReply() ? 'success' : 'gray')
                        ->helperText(fn () => WhatsappEvent::query()->needsReply()->exists()
                            ? WhatsappEvent::query()->needsReply()->distinct()->count('from').' orang tua menunggu balasan.'
                            : 'Menu pilihan & kata kunci. Ubah di Pengaturan.')
                        ->url(fn () => WhatsappEvent::query()->needsReply()->exists() ? WhatsAppInbox::getUrl() : null),
                    TextEntry::make('sender')
                        ->label('Nomor pengirim')
                        ->state(fn () => $this->connection()['number'] ?? '-')
                        ->helperText(fn () => $this->connection()['name'] ?? null),
                    TextEntry::make('due')
                        ->label('Antrian jatuh tempo')
                        ->state(fn () => $this->duePendingCount().' pesan')
                        ->url(fn () => ScheduledMessageResource::getUrl())
                        ->color('primary')
                        ->helperText('Proses lewat menu Antrian pesan.'),
                ]),
            Section::make('Webhook')
                ->description('Diperlukan untuk status diterima/dibaca, pesan masuk, dan balasan STOP.')
                ->columns(['default' => 1, 'md' => 2])
                ->collapsible()
                ->schema([
                    TextEntry::make('callback')
                        ->label('Callback URL')
                        ->state(fn () => url('/webhook/whatsapp'))
                        ->copyable()
                        ->fontFamily('mono')
                        ->helperText(fn () => request()->isSecure()
                            ? 'Daftarkan di Meta App Dashboard → WhatsApp → Configuration, lalu subscribe field "messages". Verify token: nilai WA_VERIFY_TOKEN di .env.'
                            : 'Meta hanya menerima alamat https publik. Buka halaman ini lewat URL tunnel (scripts/demo-online.ps1) untuk mendapatkan alamat yang benar.'),
                    TextEntry::make('signature')
                        ->label('Verifikasi pengirim')
                        ->state(fn () => $hasSecret() ? 'Aktif' : 'Tidak aktif')
                        ->badge()
                        ->color(fn () => $hasSecret() ? 'success' : 'warning')
                        ->helperText(fn () => $hasSecret()
                            ? null
                            : 'App secret belum diisi, sehingga siapa pun yang tahu URL ini bisa mengirim webhook palsu.'),
                ]),
            EmbeddedTable::make(),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading('Tes kirim & pesan masuk')
            ->query(WhatsappEvent::query()->with('lead'))
            ->defaultSort('id', 'desc')
            ->poll('10s')
            ->emptyStateHeading('Belum ada pesan')
            ->emptyStateDescription('Hasil tes kirim dan pesan masuk dari WhatsApp tampil di sini.')
            ->columns([
                TextColumn::make('created_at')->label('Waktu')->dateTime('d M Y H:i:s'),
                TextColumn::make('direction')
                    ->label('Arah')
                    ->badge()
                    ->formatStateUsing(fn (string $state) => $state === 'out' ? 'Keluar' : 'Masuk')
                    ->color(fn (string $state) => $state === 'out' ? 'info' : 'success'),
                TextColumn::make('number')
                    ->label('Nomor')
                    ->state(fn (WhatsappEvent $record) => Phone::display($record->direction === 'out' ? $record->to : $record->from))
                    ->description(fn (WhatsappEvent $record) => $record->lead?->parent_name),
                TextColumn::make('body')
                    ->label('Isi')
                    ->limit(80)
                    ->wrap()
                    ->tooltip(fn (WhatsappEvent $record) => $record->body)
                    ->placeholder(fn (WhatsappEvent $record) => '('.($record->type ?? 'tanpa teks').')'),
                TextColumn::make('status')
                    ->badge()
                    ->formatStateUsing(fn (string $state) => self::EVENT_STATUSES[$state] ?? $state)
                    ->color(fn (string $state) => match ($state) {
                        'read' => 'success',
                        'failed' => 'danger',
                        'simulated' => 'gray',
                        default => 'info',
                    })
                    ->placeholder('-'),
                TextColumn::make('error')->label('Keterangan')->wrap()->placeholder('-'),
            ])
            ->recordActions([
                Action::make('reply')
                    ->label('Balas')
                    ->icon(Heroicon::OutlinedArrowUturnLeft)
                    // Teks bebas hanya diizinkan WhatsApp dalam 24 jam sejak pesan masuk.
                    ->visible(fn (WhatsappEvent $record) => $record->direction === 'in'
                        && filled($record->from)
                        && $record->created_at->gt(now()->subDay()))
                    ->modalHeading(fn (WhatsappEvent $record) => 'Balas '.Phone::display($record->from))
                    ->modalDescription('Balasan langsung dikirim ke WhatsApp, walaupun mode simulasi sedang aktif.')
                    ->modalSubmitActionLabel('Kirim balasan')
                    ->schema(fn (WhatsappEvent $record) => WhatsAppReplyForm::schema(fn () => $record->lead))
                    ->action(fn (WhatsappEvent $record, array $data) => WhatsAppReplyForm::send($record->from, $record->lead, $data)),
            ]);
    }

    /** @param  Closure(): string  $send  mengembalikan wamid */
    protected function sendAndLog(string $to, string $type, string $body, Closure $send): void
    {
        $this->notifySent(app(WhatsAppConversation::class)->record($to, $type, $body, $send));
    }

    public static function notifySent(WhatsappEvent $event): void
    {
        $error = $event->error;

        $error === null
            ? Notification::make()
                ->title('Diterima Meta untuk dikirim')
                ->body('Cek HP tujuan. Status diterima/dibaca muncul di tabel jika webhook aktif.')
                ->success()->send()
            : Notification::make()->title('Gagal mengirim')->body($error)->danger()->persistent()->send();
    }

    /** @return array<string, mixed>|null hasil cek terakhir */
    protected function connection(): ?array
    {
        return Cache::get(self::CACHE_KEY);
    }

    /** @return array<string, mixed> */
    protected function refreshConnection(): array
    {
        $connection = app(WhatsAppClient::class)->checkConnection();
        Cache::put(self::CACHE_KEY, $connection, now()->addDay());

        return $connection;
    }

    protected function connectionNote(): string
    {
        $connection = $this->connection();

        if ($connection === null) {
            return 'Klik Pengaturan → Cek koneksi.';
        }

        $checked = 'Dicek '.$this->localTime($connection['checked_at']).'.';

        if (! $connection['ok']) {
            return $connection['error'].' '.$checked;
        }

        return match ($connection['expires_at']) {
            null => '',
            0 => 'Token permanen. ',
            default => 'Token berlaku sampai '.$this->localTime($connection['expires_at']).'. ',
        }.$checked;
    }

    protected function localTime(int $timestamp): string
    {
        return Carbon::createFromTimestamp($timestamp, config('app.timezone'))->translatedFormat('j M Y H:i');
    }

    /** @param  array<string, mixed>  $connection */
    protected function notifyConnection(array $connection): void
    {
        $connection['ok']
            ? Notification::make()->title('Terhubung ke Meta')->body(trim($connection['number'].' · '.$connection['name'], ' ·'))->success()->send()
            : Notification::make()->title('Koneksi WhatsApp bermasalah')->body($connection['error'])->danger()->persistent()->send();
    }

    protected function duePendingCount(): int
    {
        return ScheduledMessage::query()->where('status', 'pending')->where('scheduled_at', '<=', now())->count();
    }
}
