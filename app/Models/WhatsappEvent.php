<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Log mentah dari webhook WhatsApp (pesan masuk & status). */
class WhatsappEvent extends Model
{
    protected $fillable = ['lead_id', 'direction', 'wa_message_id', 'from', 'type', 'body', 'payload'];

    protected function casts(): array
    {
        return ['payload' => 'array'];
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }
}
