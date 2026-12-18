<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ScheduledMessage extends Model
{
    public const STATUSES = [
        'pending' => 'Menunggu',
        'simulated' => 'Simulasi (dry-run)',
        'sent' => 'Terkirim',
        'delivered' => 'Diterima',
        'read' => 'Dibaca',
        'failed' => 'Gagal',
        'skipped' => 'Dilewati',
        'cancelled' => 'Dibatalkan',
        'merged' => 'Digabung',
    ];

    protected $fillable = [
        'lead_id', 'event_id', 'template_key', 'scheduled_at', 'status', 'attempts',
        'wa_message_id', 'sent_at', 'delivered_at', 'read_at', 'error', 'parameters',
    ];

    protected function casts(): array
    {
        return [
            'scheduled_at' => 'datetime',
            'sent_at' => 'datetime',
            'delivered_at' => 'datetime',
            'read_at' => 'datetime',
            'parameters' => 'array',
        ];
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(SchoolEvent::class, 'event_id');
    }
}
