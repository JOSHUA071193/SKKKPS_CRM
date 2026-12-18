<?php

namespace App\Models;

use App\Services\WhatsAppSettings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Teks balasan siap pakai untuk percakapan WhatsApp (dalam jendela 24 jam).
 * Tidak perlu persetujuan Meta, jadi admin bebas menambah sendiri.
 * Bisa dikirim otomatis lewat menu tombol pilihan atau kata kunci.
 */
class QuickReply extends Model
{
    /** Isian otomatis yang bisa dipakai di teks balasan. */
    public const PLACEHOLDERS = [
        '{nama_ortu}' => 'nama orang tua',
        '{nama_anak}' => 'nama anak',
        '{jenjang}' => 'jenjang yang diminati',
        '{tahun_ajaran}' => 'tahun ajaran',
        '{asal_sekolah}' => 'asal sekolah anak',
        '{nama_sekolah}' => 'nama sekolah',
        '{website}' => 'website sekolah',
        '{link_pendaftaran}' => 'link pendaftaran online',
        '{jam_layanan}' => 'jam layanan Tim PMB',
    ];

    /** Maks. baris balasan cepat di menu (WhatsApp: 10 baris, 1 untuk "Chat dengan admin"). */
    public const MENU_LIMIT = 9;

    protected $fillable = [
        'title', 'keyword', 'body', 'set_status', 'show_in_menu', 'menu_label', 'menu_description', 'is_active', 'sort',
    ];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'show_in_menu' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::saving(function (QuickReply $reply) {
            $reply->keyword = filled($reply->keyword) ? static::normalizeKeyword($reply->keyword) : null;
        });
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true)->orderBy('sort')->orderBy('title');
    }

    /** Balasan cepat yang tampil di menu tombol pilihan: aktif, lengkap, maks. 9. */
    public static function forMenu(): Collection
    {
        return static::query()->active()->where('show_in_menu', true)->get()
            ->reject(fn (QuickReply $reply) => $reply->isIncomplete())
            ->take(self::MENU_LIMIT)
            ->values();
    }

    public static function findByKeyword(?string $text): ?self
    {
        $keyword = static::normalizeKeyword((string) $text);

        return $keyword === '' ? null : static::query()->where('is_active', true)->where('keyword', $keyword)->first();
    }

    /** "  syarat! " → "SYARAT" */
    public static function normalizeKeyword(string $text): string
    {
        $text = preg_replace('/[^A-Z0-9 ]+/', '', Str::upper(Str::ascii($text)));

        return trim(preg_replace('/\s+/', ' ', $text));
    }

    public function menuLabel(): string
    {
        return mb_substr($this->menu_label ?: $this->title, 0, 24);
    }

    /** Masih ada bagian [ … ] yang harus dilengkapi admin. */
    public function isIncomplete(): bool
    {
        return static::hasUnfilledPart($this->body);
    }

    public static function hasUnfilledPart(?string $text): bool
    {
        return (bool) preg_match('/\[[^\[\]\n]{1,60}\]/u', (string) $text);
    }

    /**
     * Isi teks dengan data lead. Isian yang datanya kosong diganti tanda "-";
     * nama orang tua yang tidak diketahui dikosongkan ("Halo Bapak/Ibu, ...").
     */
    public function render(?Lead $lead): string
    {
        return static::fillPlaceholders($this->body, $lead);
    }

    public static function fillPlaceholders(string $text, ?Lead $lead): string
    {
        $text = strtr($text, static::valuesFor($lead));

        return preg_replace(['/ +([,.!?])/u', '/ {2,}/u'], ['$1', ' '], $text);
    }

    /** @return array<string, string> */
    public static function valuesFor(?Lead $lead): array
    {
        return [
            '{nama_ortu}' => $lead?->parent_name ?: '',
            '{nama_anak}' => $lead?->child_name ?: '-',
            '{jenjang}' => $lead?->levelsLabel() ?: '-',
            // Disimpan "2027-2028", ditulis "2027/2028" di pesan.
            '{tahun_ajaran}' => $lead?->school_year ? str_replace('-', '/', $lead->school_year) : '-',
            '{asal_sekolah}' => $lead?->current_school ?: '-',
            '{nama_sekolah}' => config('crm.school_name'),
            '{website}' => config('crm.website_url'),
            '{link_pendaftaran}' => config('crm.pmb_url'),
            '{jam_layanan}' => (string) app(WhatsAppSettings::class)->get('service_hours'),
        ];
    }

    public static function placeholderHelp(): string
    {
        return collect(static::PLACEHOLDERS)
            ->map(fn (string $label, string $code) => "{$code} = {$label}")
            ->implode(', ');
    }
}
