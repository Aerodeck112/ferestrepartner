<?php

namespace App\Services\Prospecting;

use App\Models\Company;
use App\Models\LeadTask;
use App\Models\Opportunity;
use App\Models\Prospect;
use App\Support\Prospecting;
use Illuminate\Support\Facades\DB;

/**
 * Prospect → CRM: links to the company the CRM already has (same CUI, domain or name in the same town) or creates it,
 * optionally with a B2B opportunity at "Identificată" and a follow-up task. The prospect keeps its history.
 */
class CrmImport
{
    /** @return array{company: Company, created: bool, opportunity: ?Opportunity, task: ?LeadTask} */
    public function import(Prospect $p, array $o = []): array
    {
        return DB::transaction(function () use ($p, $o) {
            $cat = Prospecting::CATEGORIES[$p->category] ?? null;
            $company = $p->company ?? (new Dedupe)->find($p->only(['name', 'website', 'cui', 'city']), $p->id)['company'];
            $created = false;
            if (! $company) {
                $company = Company::create([
                    'name' => $p->name, 'kind' => $p->country !== 'RO' && ($cat['kind'] ?? '') === 'company' ? 'international' : ($cat['kind'] ?? 'other'),
                    'cui' => $p->cui, 'website' => $p->website, 'phone' => $p->phone, 'email' => $p->email,
                    'address' => $p->address, 'city' => $p->city, 'county' => $p->county, 'country' => $p->country,
                    'tags' => array_values(array_filter(['Prospectare B2B', $cat['label'] ?? null])),
                    'notes' => trim(implode("\n", array_filter([
                        'Din prospectare B2B: '.(Prospecting::SOURCES[$p->source] ?? $p->source).($p->verified_source ? ', date confirmate pe '.$p->verified_source : '').'.',
                        $p->reason ? 'De ce: '.$p->reason : null,
                        'Scor de oportunitate (estimare): '.$p->score.'/100.',
                    ]))),
                    'assigned_to' => $o['assigned_to'] ?? $p->assigned_to ?? auth()->id(),
                ]);
                $created = true;
            }

            $opportunity = null;
            if (! empty($o['opportunity'])) {
                $opportunity = Opportunity::create([
                    'title' => $o['opportunity_title'] ?? 'Colaborare — '.$company->name, 'company_id' => $company->id,
                    'kind' => $cat['opportunity'] ?? 'other', 'stage' => 'identified', 'value' => $o['value'] ?? null,
                    'next_step' => $o['next_step'] ?? 'Primul contact', 'assigned_to' => $o['assigned_to'] ?? $company->assigned_to,
                    'notes' => $p->reason,
                ]);
            }

            $p->forceFill(['company_id' => $company->id, 'status' => 'imported'])->save();
            LeadTask::where('prospect_id', $p->id)->whereNull('company_id')->update(['company_id' => $company->id]);

            $task = null;
            if (! empty($o['follow_up_at'])) {
                $task = LeadTask::create(['prospect_id' => $p->id, 'company_id' => $company->id, 'opportunity_id' => $opportunity?->id,
                    'type' => 'follow_up', 'title' => $o['follow_up_title'] ?? 'Primul contact: '.$company->name,
                    'due_at' => $o['follow_up_at'], 'assigned_to' => $o['assigned_to'] ?? $company->assigned_to, 'created_by' => auth()->id()]);
            }
            $p->log('crm', ($created ? 'Creată în CRM ca firmă nouă' : 'Legată de firma existentă din CRM').': '.$company->name
                .($opportunity ? ', cu oportunitate B2B' : '').($task ? ', cu follow-up' : '').'.', 'ok', ['company_id' => $company->id, 'opportunity_id' => $opportunity?->id]);

            return compact('company', 'created', 'opportunity', 'task');
        });
    }
}
