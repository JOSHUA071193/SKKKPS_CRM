<?php

namespace App\Models;

use App\Observers\SchoolEventObserver;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Acara sekolah (Open House, KK Fair, dll). Tabel: events.
 */
#[ObservedBy([SchoolEventObserver::class])]
class SchoolEvent extends Model
{
    protected $table = 'events';

    protected $fillable = [
        'name', 'type', 'level', 'school_year', 'starts_at', 'location', 'maps_url',
        'description', 'invitations_sent_at',
    ];

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'invitations_sent_at' => 'datetime',
        ];
    }

    public function invitations(): HasMany
    {
        return $this->hasMany(EventInvitation::class, 'event_id');
    }

    public function scheduledMessages(): HasMany
    {
        return $this->hasMany(ScheduledMessage::class, 'event_id');
    }

    public function typeLabel(): string
    {
        return config('crm.event_types')[$this->type] ?? $this->type;
    }

    /** Contoh: "Sabtu, 17 Januari 2027 pukul 09.00 WIB" */
    public function formattedSchedule(): string
    {
        return $this->starts_at->locale('id')->translatedFormat('l, j F Y').
            ' pukul '.$this->starts_at->format('H.i').' WIB';
    }
}
