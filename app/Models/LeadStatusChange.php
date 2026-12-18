<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Jejak perubahan status lead: dasar perhitungan KPI per tahap funnel. */
class LeadStatusChange extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['lead_id', 'from', 'to', 'user_id', 'reason'];

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
