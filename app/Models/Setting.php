<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Pengaturan key/value yang diubah dari admin panel. Lihat App\Services\WhatsAppSettings. */
class Setting extends Model
{
    protected $primaryKey = 'key';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = ['key', 'value'];
}
