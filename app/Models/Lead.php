<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Auth;

class Lead extends Model
{
    /** Alasan perubahan status berikutnya, dicatat di riwayat (tidak disimpan di tabel leads). */
    public ?string $statusReason = null;

    protected $fillable = [
        'parent_name', 'whatsapp', 'email', 'child_name', 'levels', 'school_year', 'current_school',
        'interest_open_house', 'interest_kk_fair', 'question', 'heard_from', 'heard_from_other',
        'source', 'utm_source', 'utm_medium', 'utm_campaign', 'referrer',
        'consent_whatsapp', 'consent_at', 'privacy_accepted_at', 'opted_out_at', 'status', 'admin_notes',
        'last_contacted_at', 'last_reply_at', 'ip_address', 'user_agent',
    ];

    protected function casts(): array
    {
        return [
            'levels' => 'array',
            'heard_from' => 'array',
            'interest_open_house' => 'boolean',
            'interest_kk_fair' => 'boolean',
            'consent_whatsapp' => 'boolean',
            'consent_at' => 'datetime',
            'privacy_accepted_at' => 'datetime',
            'opted_out_at' => 'datetime',
            'last_contacted_at' => 'datetime',
            'last_reply_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // Minat Open House / KK Fair = tahap "Interested" di strategi PMB.
        static::saving(function (Lead $lead) {
            $interestChanged = ! $lead->exists || $lead->isDirty(['interest_open_house', 'interest_kk_fair']);

            if ($interestChanged && $lead->isInterestedInEvents() && in_array($lead->status ?? 'baru', ['baru', 'dihubungi'], true)) {
                $lead->status = 'tertarik';
                $lead->statusReason ??= 'Mencentang minat Open House / KK Fair';
            }
        });

        static::created(function (Lead $lead) {
            $lead->recordStatusChange(null);

            // Pesan WhatsApp dari nomor ini yang masuk sebelum lead dibuat ikut tersambung.
            WhatsappEvent::query()
                ->whereNull('lead_id')
                ->where(fn ($q) => $q->where('from', $lead->whatsapp)->orWhere('to', $lead->whatsapp))
                ->update(['lead_id' => $lead->id]);
        });

        static::updated(function (Lead $lead) {
            if ($lead->wasChanged('status')) {
                $lead->recordStatusChange($lead->getOriginal('status'));
            }
        });
    }

    protected function recordStatusChange(?string $from): void
    {
        $this->statusChanges()->create([
            'from' => $from,
            'to' => $this->status ?? 'baru',
            'user_id' => Auth::id(),
            'reason' => $this->statusReason ?? ($from === null ? 'Lead masuk' : (Auth::check() ? 'Diubah admin' : null)),
        ]);

        $this->statusReason = null;
    }

    public function statusChanges(): HasMany
    {
        return $this->hasMany(LeadStatusChange::class)->latest('id');
    }

    public function whatsappEvents(): HasMany
    {
        return $this->hasMany(WhatsappEvent::class);
    }

    public function invitations(): HasMany
    {
        return $this->hasMany(EventInvitation::class);
    }

    public function scheduledMessages(): HasMany
    {
        return $this->hasMany(ScheduledMessage::class);
    }

    /** Lead yang boleh dikirimi pesan WhatsApp otomatis. */
    public function scopeMessageable(Builder $query): Builder
    {
        return $query->where('consent_whatsapp', true)
            ->whereNull('opted_out_at')
            ->where('status', '!=', 'tidak_berminat');
    }

    public function canReceiveMessages(): bool
    {
        return $this->consent_whatsapp
            && $this->opted_out_at === null
            && $this->status !== 'tidak_berminat';
    }

    public function isInterestedInEvents(): bool
    {
        return (bool) $this->interest_open_house || (bool) $this->interest_kk_fair;
    }

    /** Segmen A–D berdasarkan minat acara (lihat config crm.segments). */
    public function segment(): string
    {
        return match (true) {
            $this->interest_open_house && $this->interest_kk_fair => 'A',
            (bool) $this->interest_open_house => 'B',
            (bool) $this->interest_kk_fair => 'C',
            default => 'D',
        };
    }

    public function scopeInSegment(Builder $query, string $segment): Builder
    {
        [$openHouse, $kkFair] = match ($segment) {
            'A' => [true, true],
            'B' => [true, false],
            'C' => [false, true],
            default => [false, false],
        };

        return $query->where('interest_open_house', $openHouse)->where('interest_kk_fair', $kkFair);
    }

    /** Lead yang memilih jenjang ini (kolom JSON levels). */
    public function scopeWithLevel(Builder $query, string $level): Builder
    {
        return $query->whereJsonContains('levels', $level);
    }

    /** Contoh: "KB-TK & SD-1" */
    public function levelsLabel(string $glue = ' & '): string
    {
        $labels = config('crm.levels');

        return collect($this->levels ?? [])
            ->map(fn ($code) => $labels[$code] ?? $code)
            ->implode($glue);
    }

    /** Contoh: "Sosial Media Resmi, Lainnya: brosur gereja" */
    public function heardFromLabel(string $glue = ', '): string
    {
        $options = config('crm.heard_from_options');

        return collect($this->heard_from ?? [])
            ->map(function ($code) use ($options) {
                $label = $options[$code]['label'] ?? $code;

                return $code === 'lainnya' && filled($this->heard_from_other)
                    ? $label.': '.$this->heard_from_other
                    : $label;
            })
            ->implode($glue);
    }

    public function sourceLabel(): string
    {
        return config('crm.sources')[$this->source] ?? ($this->source ?: '-');
    }

    public function statusLabel(): string
    {
        return config('crm.lead_statuses')[$this->status] ?? $this->status;
    }

    public function whatsappUrl(?string $text = null): string
    {
        return 'https://wa.me/'.$this->whatsapp.($text ? '?text='.rawurlencode($text) : '');
    }

    /**
     * Naikkan status hanya jika tahap baru lebih jauh di funnel
     * (status tidak pernah mundur otomatis).
     */
    public function advanceStatus(string $to, ?string $reason = null): void
    {
        $order = array_keys(config('crm.lead_statuses'));
        $current = array_search($this->status, $order, true);
        $target = array_search($to, $order, true);

        if ($this->status === 'tidak_berminat' || $target === false) {
            return;
        }

        if ($current === false || $target > $current) {
            $this->statusReason = $reason;
            $this->update(['status' => $to]);
        }
    }
}
