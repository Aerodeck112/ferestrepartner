<?php

namespace App\Services\Prospecting;

use App\Models\Company;
use App\Models\Prospect;
use App\Models\ProspectExclusion;
use App\Support\CrmLink;
use App\Support\Prospecting;

/**
 * Finds a firm we already know: among prospects (same Google place, CUI, site domain, or same name in the same town)
 * and among CRM companies (CUI, site domain, or same name in the same town).
 */
class Dedupe
{
    /** @var array<string, int>|null domain => company id */
    protected ?array $companyDomains = null;

    /** @return array{prospect: ?Prospect, company: ?Company, excluded: bool} */
    public function find(array $a, ?int $ignoreId = null): array
    {
        $ref = $a['source_ref'] ?? null;
        $domain = Prospecting::domainOf($a['website'] ?? null);
        $cui = filled($a['cui'] ?? null) ? strtoupper(preg_replace('/^RO|\s+/i', '', $a['cui'])) : null;
        $key = CrmLink::companyKey($a['name'] ?? '');
        $city = filled($a['city'] ?? null) ? Prospecting::key($a['city']) : null;

        $excluded = ProspectExclusion::covers($ref, $domain, $a['email'] ?? null); // turned down, already written to, or asked not to be contacted

        $sameName = function ($q) use ($key, $city) {
            if ($key === '') {
                return null;
            }
            $rows = $q->where('name_key', $key)->get();

            return $rows->first(fn ($r) => ! $city || ! $r->city || Prospecting::key($r->city) === $city);
        };

        $prospect = Prospect::query()->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))
            ->where(function ($q) use ($ref, $domain, $cui) {
                $q->whereRaw('1 = 0');
                $ref && $q->orWhere(fn ($w) => $w->where('source', 'google_places')->where('source_ref', $ref));
                $domain && $q->orWhere('domain', $domain);
                $cui && $q->orWhere('cui', $cui);
            })->first()
            ?? $sameName(Prospect::query()->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId)));

        $company = ($cui ? Company::where('cui', $cui)->first() : null)
            ?? ($domain && ($id = $this->companyDomains()[$domain] ?? null) ? Company::find($id) : null)
            ?? $sameName(Company::query());

        return ['prospect' => $prospect, 'company' => $company, 'excluded' => $excluded];
    }

    protected function companyDomains(): array
    {
        if ($this->companyDomains === null) {
            $this->companyDomains = [];
            Company::whereNotNull('website')->get(['id', 'website'])->each(function ($c) {
                if ($d = Prospecting::domainOf($c->website)) {
                    $this->companyDomains[$d] ??= $c->id;
                }
            });
        }

        return $this->companyDomains;
    }
}
