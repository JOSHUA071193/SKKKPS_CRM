<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MessageTemplate extends Model
{
    public const KEYS = [
        'thank_you' => 'H+0 · Ucapan terima kasih',
        'school_intro' => 'H+2 · Pengenalan sekolah',
        'event_invite' => 'Undangan acara',
        'reminder_h7' => 'H-7 · Pengingat acara',
        'reminder_h1' => 'H-1 · Pengingat acara',
        'post_event' => 'H+1 · Tindak lanjut pasca acara',
    ];

    protected $fillable = [
        'key', 'name', 'wa_template_name', 'language', 'category',
        'body_example', 'parameters_hint', 'is_active',
    ];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public static function forKey(string $key): ?self
    {
        return static::query()->where('key', $key)->first();
    }
}
