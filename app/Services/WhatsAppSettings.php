<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Crypt;

/**
 * Pengaturan WhatsApp: nilai dari admin panel (tabel settings) diutamakan,
 * kalau kosong memakai .env lewat config('crm.whatsapp').
 */
class WhatsAppSettings
{
    /** Kunci yang boleh diubah dari admin panel. */
    public const EDITABLE = ['dry_run', 'phone_number_id', 'access_token', 'app_secret', 'auto_reply', 'service_hours'];

    /** Disimpan terenkripsi dan tidak pernah ditampilkan lagi. */
    protected const SECRET = ['access_token', 'app_secret'];

    protected const PREFIX = 'whatsapp.';

    /** @var array<string, string>|null */
    protected ?array $stored = null;

    public function get(string $key): mixed
    {
        return $this->stored()[$key] ?? config("crm.whatsapp.{$key}");
    }

    /** Mode simulasi: pesan ke lead hanya dicatat, tidak dikirim. */
    public function isDryRun(): bool
    {
        return filter_var($this->get('dry_run'), FILTER_VALIDATE_BOOLEAN);
    }

    /** Balasan otomatis untuk pesan masuk (menu pilihan, kata kunci, HADIR). */
    public function isAutoReply(): bool
    {
        return $this->isConfigured() && filter_var($this->get('auto_reply'), FILTER_VALIDATE_BOOLEAN);
    }

    public function isConfigured(): bool
    {
        return filled($this->get('phone_number_id')) && filled($this->get('access_token'));
    }

    /** Pesan ke lead benar-benar dikirim. */
    public function isLive(): bool
    {
        return ! $this->isDryRun() && $this->isConfigured();
    }

    public function isFromPanel(string $key): bool
    {
        return isset($this->stored()[$key]);
    }

    /** @param  array<string, string|bool>  $values */
    public function save(array $values): void
    {
        foreach (array_intersect_key($values, array_flip(self::EDITABLE)) as $key => $value) {
            $value = is_bool($value) ? ($value ? '1' : '0') : trim($value);

            Setting::updateOrCreate(
                ['key' => self::PREFIX.$key],
                ['value' => in_array($key, self::SECRET, true) ? Crypt::encryptString($value) : $value],
            );
        }

        $this->stored = null;
    }

    /** Ingat nomor pengirim yang tersambung (diisi otomatis setiap cek koneksi berhasil). */
    public function rememberDisplayNumber(?string $number): void
    {
        $digits = preg_replace('/\D/', '', (string) $number);

        if ($digits === '' || $digits === ($this->stored()['display_number'] ?? null)) {
            return;
        }

        Setting::updateOrCreate(['key' => self::PREFIX.'display_number'], ['value' => $digits]);
        $this->stored = null;
    }

    /**
     * Nomor WhatsApp sekolah untuk tombol "chat" di website (format 62xxx):
     * nomor pengirim yang tersambung, atau CRM_SCHOOL_WHATSAPP jika belum pernah tersambung.
     */
    public function contactNumber(): string
    {
        return $this->stored()['display_number'] ?? (string) config('crm.school_whatsapp');
    }

    /** Hapus kredensial dari panel sehingga kembali memakai .env. */
    public function forgetCredentials(): void
    {
        Setting::query()
            ->whereIn('key', [self::PREFIX.'phone_number_id', self::PREFIX.'access_token', self::PREFIX.'app_secret'])
            ->delete();

        $this->stored = null;
    }

    /** @return array<string, string> */
    protected function stored(): array
    {
        if ($this->stored !== null) {
            return $this->stored;
        }

        try {
            $rows = Setting::query()->where('key', 'like', self::PREFIX.'%')->pluck('value', 'key');
        } catch (QueryException) {
            // Migrasi belum dijalankan: pakai .env saja.
            return $this->stored = [];
        }

        $stored = [];

        foreach ($rows as $key => $value) {
            $key = substr($key, strlen(self::PREFIX));

            if (in_array($key, self::SECRET, true)) {
                try {
                    $value = Crypt::decryptString((string) $value);
                } catch (DecryptException) {
                    continue; // APP_KEY berubah: nilai lama tidak bisa dibaca lagi.
                }
            }

            if (filled($value)) {
                $stored[$key] = $value;
            }
        }

        return $this->stored = $stored;
    }
}
