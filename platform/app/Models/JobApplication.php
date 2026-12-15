<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

/** An application sent from the "Carieră" page. Kept apart from customer requests; deleted after RETENTION_MONTHS. */
class JobApplication extends Model
{
    public const RETENTION_MONTHS = 12;

    public const STATUSES = ['new' => 'Nouă', 'contacted' => 'Contactat', 'interview' => 'Interviu', 'hired' => 'Angajat', 'rejected' => 'Respinsă'];

    public const EXPERIENCE = ['none' => 'Fără experiență', 'lt1' => 'Sub 1 an', '1-3' => '1–3 ani', 'gt3' => 'Peste 3 ani'];

    protected $fillable = ['position', 'name', 'phone', 'email', 'city', 'experience', 'message', 'cv_path', 'cv_name', 'status', 'notes',
        'consent_text', 'locale', 'ip_hash'];

    protected static function booted(): void
    {
        static::deleting(function (JobApplication $a) {
            if ($a->cv_path) {
                Storage::disk('private')->delete($a->cv_path);
            }
        });
    }
}
