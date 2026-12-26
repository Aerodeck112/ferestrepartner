<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Something the panel asked a tablet to do; the tablet confirms it in its next report. */
class KioskCommand extends Model
{
    public const TYPES = [
        'reload' => 'Reîncarcă catalogul',
        'clear' => 'Golește memoria și reîncarcă',
        'restart' => 'Repornește aplicația',
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['done_at' => 'datetime'];
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(KioskDevice::class, 'kiosk_device_id');
    }
}
