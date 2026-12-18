<?php

namespace App\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * Klien minimal WhatsApp Cloud API: kirim template, kirim teks, dan cek koneksi.
 */
class WhatsAppClient
{
    /** Penjelasan untuk kode error Meta yang paling sering muncul saat setup. */
    protected const HINTS = [
        10 => 'Token tidak punya izin whatsapp_business_messaging.',
        100 => 'Periksa Phone Number ID dan izin token (whatsapp_business_messaging & whatsapp_business_management).',
        190 => 'Access token tidak berlaku lagi. Buat token baru di Meta lalu simpan lewat menu Koneksi WhatsApp → Pengaturan → Kredensial.',
        200 => 'Token tidak punya izin untuk nomor ini.',
        131030 => 'Nomor tujuan belum terdaftar. Selama memakai nomor tes Meta, tambahkan dulu nomor ini di API Setup → To → Manage phone number list.',
        131047 => 'Teks bebas hanya bisa dikirim dalam 24 jam setelah orang tersebut mengirim pesan. Pakai template.',
        131058 => 'Template hello_world hanya bisa dikirim dari nomor tes Meta. Pakai template milik sekolah.',
        132000 => 'Jumlah variabel {{n}} tidak sama dengan template yang disetujui Meta.',
        132001 => 'Template tidak ditemukan: nama/kode bahasa berbeda dari WhatsApp Manager atau belum disetujui.',
        133010 => 'Nomor pengirim belum diregistrasi ke Cloud API.',
    ];

    public function __construct(protected WhatsAppSettings $settings) {}

    public function isConfigured(): bool
    {
        return $this->settings->isConfigured();
    }

    /**
     * @param  array<int, string>  $bodyParameters  nilai untuk {{1}}, {{2}}, ...
     * @return string ID pesan dari WhatsApp (wamid....)
     */
    public function sendTemplate(string $to, string $templateName, string $language, array $bodyParameters = []): string
    {
        $template = [
            'name' => $templateName,
            'language' => ['code' => $language],
        ];

        if ($bodyParameters !== []) {
            $template['components'] = [[
                'type' => 'body',
                'parameters' => array_map(
                    fn ($value) => ['type' => 'text', 'text' => (string) $value],
                    array_values($bodyParameters),
                ),
            ]];
        }

        return $this->send($to, ['type' => 'template', 'template' => $template]);
    }

    /** Teks bebas: hanya sampai bila penerima mengirim pesan dalam 24 jam terakhir. */
    public function sendText(string $to, string $body): string
    {
        return $this->send($to, ['type' => 'text', 'text' => ['body' => $body]]);
    }

    /**
     * Pesan daftar pilihan (interactive list). Seperti teks bebas, hanya bisa dikirim dalam 24 jam
     * setelah penerima mengirim pesan, tetapi tidak perlu persetujuan Meta.
     * Batas WhatsApp: maks. 10 baris, judul baris 24 karakter, deskripsi 72, teks tombol 20.
     *
     * @param  array<int, array{id: string, title: string, description?: string|null}>  $rows
     */
    public function sendList(string $to, string $body, string $button, string $sectionTitle, array $rows, ?string $footer = null): string
    {
        $interactive = [
            'type' => 'list',
            'body' => ['text' => mb_substr($body, 0, 1024)],
            'action' => [
                'button' => mb_substr($button, 0, 20),
                'sections' => [[
                    'title' => mb_substr($sectionTitle, 0, 24),
                    'rows' => array_map(fn (array $row) => array_filter([
                        'id' => mb_substr($row['id'], 0, 200),
                        'title' => mb_substr($row['title'], 0, 24),
                        'description' => filled($row['description'] ?? null) ? mb_substr($row['description'], 0, 72) : null,
                    ]), array_slice($rows, 0, 10)),
                ]],
            ],
        ];

        if (filled($footer)) {
            $interactive['footer'] = ['text' => mb_substr($footer, 0, 60)];
        }

        return $this->send($to, ['type' => 'interactive', 'interactive' => $interactive]);
    }

    /**
     * Cek token & nomor ke Meta tanpa mengirim pesan.
     *
     * @return array{ok: bool, error: ?string, number: ?string, name: ?string, quality: ?string, expires_at: ?int, checked_at: int}
     */
    public function checkConnection(): array
    {
        $result = [
            'ok' => false, 'error' => null, 'number' => null, 'name' => null,
            'quality' => null, 'expires_at' => null, 'checked_at' => now()->getTimestamp(),
        ];

        if (! $this->isConfigured()) {
            return ['error' => 'Phone Number ID atau access token belum diisi.'] + $result;
        }

        try {
            $response = $this->http()->get($this->url(), [
                'fields' => 'display_phone_number,verified_name,quality_rating',
            ]);

            if ($response->failed()) {
                return ['error' => $this->errorMessage($response)] + $result;
            }

            $this->settings->rememberDisplayNumber($response->json('display_phone_number'));

            return [
                'ok' => true,
                'number' => $response->json('display_phone_number'),
                'name' => $response->json('verified_name'),
                'quality' => $response->json('quality_rating'),
                'expires_at' => $this->tokenExpiry(),
            ] + $result;
        } catch (Throwable $e) {
            return ['error' => 'Tidak bisa menghubungi Meta: '.$this->redact($e->getMessage())] + $result;
        }
    }

    /** Waktu kedaluwarsa token; 0 = permanen, null = tidak diketahui. */
    protected function tokenExpiry(): ?int
    {
        try {
            $expiresAt = $this->http()
                ->get("https://graph.facebook.com/{$this->settings->get('api_version')}/debug_token", [
                    'input_token' => $this->settings->get('access_token'),
                ])
                ->json('data.expires_at');

            return $expiresAt === null ? null : (int) $expiresAt;
        } catch (Throwable) {
            return null;
        }
    }

    /** @param  array<string, mixed>  $payload */
    protected function send(string $to, array $payload): string
    {
        $response = $this->http()->post($this->url('/messages'), [
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => $to,
        ] + $payload);

        if ($response->failed()) {
            throw new RuntimeException($this->errorMessage($response));
        }

        $id = $response->json('messages.0.id');

        if (! $id) {
            throw new RuntimeException('WhatsApp API tidak mengembalikan message id: '.$response->body());
        }

        return $id;
    }

    protected function http(): PendingRequest
    {
        return Http::withToken($this->settings->get('access_token'))->acceptJson()->timeout(20);
    }

    protected function url(string $path = ''): string
    {
        return "https://graph.facebook.com/{$this->settings->get('api_version')}/{$this->settings->get('phone_number_id')}{$path}";
    }

    protected function errorMessage(Response $response): string
    {
        $code = $response->json('error.code');
        $detail = $response->json('error.error_data.details')
            ?? $response->json('error.message')
            ?? $response->body();

        return trim("WhatsApp API {$response->status()}".($code ? " (kode {$code})" : '').': '.rtrim($detail, '. ').'. '.static::hint($code));
    }

    public static function hint(int|string|null $code): string
    {
        return self::HINTS[(int) $code] ?? '';
    }

    protected function redact(string $message): string
    {
        return str_replace([
            (string) $this->settings->get('access_token'),
            rawurlencode((string) $this->settings->get('access_token')),
        ], '[token]', $message);
    }
}
