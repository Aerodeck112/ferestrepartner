<?php

namespace App\Services\Prospecting;

use App\Models\Prospect;
use App\Support\Prospecting;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * ANAF public register of economic operators (free, no key): official name, registered office, CAEN code, active or
 * inactive. A legally accessible public source in the sense of brief §15.
 */
class Anaf
{
    /** @return array{ok: bool, found?: bool, data?: array, error?: string} */
    public function lookup(string $cui): array
    {
        $cui = preg_replace('/\D/', '', $cui);
        if ($cui === '' || strlen($cui) > 10) {
            return ['ok' => false, 'error' => 'CUI invalid.'];
        }
        try {
            $res = Http::timeout(20)->acceptJson()->asJson()
                ->post(config('services.anaf.endpoint'), [['cui' => (int) $cui, 'data' => now('Europe/Bucharest')->toDateString()]]);
        } catch (\Throwable $e) {
            return ['ok' => false, 'error' => 'ANAF nu răspunde: '.Str::limit($e->getMessage(), 120)];
        }
        if (! $res->successful() || ! is_array($res->json('found'))) {
            return ['ok' => false, 'error' => 'ANAF a răspuns cu eroarea '.$res->status().'.'];
        }
        $row = $res->json('found.0');
        if (! $row) {
            return ['ok' => true, 'found' => false];
        }
        $g = $row['date_generale'] ?? [];
        $seat = $row['adresa_sediu_social'] ?? [];
        $inactive = (bool) ($row['stare_inactiv']['statusInactivi'] ?? false) || filled($row['stare_inactiv']['dataRadiere'] ?? null);

        return ['ok' => true, 'found' => true, 'data' => [
            'name' => trim((string) ($g['denumire'] ?? '')),
            'address' => trim((string) ($g['adresa'] ?? '')),
            'reg_com' => $g['nrRegCom'] ?? null,
            'caen' => filled($g['cod_CAEN'] ?? null) ? (string) $g['cod_CAEN'] : null,
            'city' => self::city($seat['sdenumire_Localitate'] ?? null),
            'county' => Prospecting::county($seat['sdenumire_Judet'] ?? null),
            'registered' => $g['stare_inregistrare'] ?? null,
            'inactive' => $inactive,
            'vat' => (bool) ($row['inregistrare_scop_Tva']['scpTVA'] ?? false),
        ]];
    }

    /** Runs the lookup for a prospect, stores what the register says and writes the history entry. */
    public function check(Prospect $p): array
    {
        $r = $this->lookup((string) $p->cui);
        if (! $r['ok']) {
            $p->log('registry', $r['error'], 'error');

            return $r;
        }
        if (! $r['found']) {
            $p->forceFill(['registry_status' => 'not_found'])->save();
            $p->log('registry', 'CUI '.$p->cui.' nu apare în registrul ANAF.', 'warning');

            return $r;
        }
        $d = $r['data'];
        $p->forceFill([
            'registry_status' => $d['inactive'] ? 'inactive' : 'active',
            'caen' => $d['caen'] ?? $p->caen,
            'activity' => $p->activity ?: ($d['caen'] ? 'CAEN '.$d['caen'] : null),
        ])->save();
        $p->log('registry', ($d['inactive'] ? 'Inactivă' : 'Activă').' la ANAF: '.$d['name'].($d['caen'] ? ', CAEN '.$d['caen'] : '').'. '.$d['address'],
            $d['inactive'] ? 'warning' : 'ok', $d);

        return $r;
    }

    protected static function city(?string $s): ?string
    {
        if (blank($s)) {
            return null;
        }
        $s = preg_replace('/^(Mun\.|Municipiul|Oraș|Oras|Ors\.|Com\.|Comuna|Sat)\s*/iu', '', trim($s));
        $s = preg_replace('/^Sector \d+ Mun\. /iu', '', $s);

        return mb_convert_case(mb_strtolower($s), MB_CASE_TITLE);
    }
}
