<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EventInvitation extends Model
{
    protected $fillable = ['event_id', 'lead_id', 'status', 'invited_at', 'attended_at'];

    protected function casts(): array
    {
        return [
            'invited_at' => 'datetime',
            'attended_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // Tandai hadir → isi waktu hadir dan naikkan status lead.
        static::saving(function (EventInvitation $invitation) {
            if ($invitation->isDirty('status') && $invitation->status === 'hadir' && ! $invitation->attended_at) {
                $invitation->attended_at = now();
            }
        });

        static::saved(function (EventInvitation $invitation) {
            if ($invitation->wasChanged('status') || $invitation->wasRecentlyCreated) {
                if ($invitation->status === 'hadir') {
                    $invitation->lead?->advanceStatus('hadir_acara', 'Ditandai hadir di '.($invitation->event?->name ?? 'acara'));
                }
            }
        });
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(SchoolEvent::class, 'event_id');
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }
}
