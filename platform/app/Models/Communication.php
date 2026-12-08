<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One exchange with a client (brief §13 "Istoric comunicări"): call, e-mail, WhatsApp, meeting, site visit.
 * Stored with every record it concerns (contact, company, request, opportunity, project) so each one shows it.
 */
class Communication extends Model
{
    public const CHANNELS = [
        'call' => 'Apel', 'email' => 'E-mail', 'whatsapp' => 'WhatsApp', 'meeting' => 'Întâlnire / showroom',
        'visit' => 'Vizită pe șantier', 'sms' => 'SMS', 'other' => 'Altceva',
    ];

    public const ICONS = [
        'call' => 'heroicon-o-phone', 'email' => 'heroicon-o-envelope', 'whatsapp' => 'heroicon-o-chat-bubble-oval-left',
        'meeting' => 'heroicon-o-users', 'visit' => 'heroicon-o-map-pin', 'sms' => 'heroicon-o-device-phone-mobile', 'other' => 'heroicon-o-ellipsis-horizontal',
    ];

    public const DIRECTIONS = ['out' => 'Inițiată de noi', 'in' => 'Venită de la client'];

    protected $fillable = ['channel', 'direction', 'occurred_at', 'subject', 'summary', 'user_id', 'contact_id', 'company_id', 'lead_id', 'opportunity_id', 'crm_project_id'];

    protected $casts = ['occurred_at' => 'datetime'];

    protected $attributes = ['direction' => 'out'];

    protected static function booted(): void
    {
        // fill in the person and the firm from the record it was logged on
        static::creating(function (Communication $c) {
            $c->occurred_at ??= now();
            foreach ([$c->lead, $c->opportunity, $c->project] as $parent) {
                if ($parent) {
                    $c->contact_id ??= $parent->contact_id;
                    $c->company_id ??= $parent->company_id;
                }
            }
            $c->company_id ??= $c->contact?->company_id;
        });
    }

    public function user(): BelongsTo { return $this->belongsTo(User::class); }
    public function contact(): BelongsTo { return $this->belongsTo(Contact::class); }
    public function company(): BelongsTo { return $this->belongsTo(Company::class); }
    public function lead(): BelongsTo { return $this->belongsTo(Lead::class); }
    public function opportunity(): BelongsTo { return $this->belongsTo(Opportunity::class); }
    public function project(): BelongsTo { return $this->belongsTo(CrmProject::class, 'crm_project_id'); }
}
