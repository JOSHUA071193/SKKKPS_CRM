<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Pesan masuk dari webhook, serta pesan keluar di luar antrian (tes kirim & balasan admin). */
class WhatsappEvent extends Model
{
    protected $fillable = ['lead_id', 'direction', 'wa_message_id', 'from', 'to', 'type', 'status', 'attention', 'resolved_at', 'body', 'error', 'payload'];

    /** Pesan masuk yang perlu ditangani staf (daftar "Belum dibalas"). */
    public const ATTENTIONS = [
        'minta_admin' => 'Minta admin',
        'pertanyaan' => 'Pertanyaan',
    ];

    protected function casts(): array
    {
        return ['payload' => 'array', 'resolved_at' => 'datetime'];
    }

    public function scopeNeedsReply(Builder $query): Builder
    {
        return $query->where('direction', 'in')->whereNotNull('attention')->whereNull('resolved_at');
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }
}
