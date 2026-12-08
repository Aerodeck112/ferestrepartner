<?php

namespace App\Services\Prospecting;

use App\Models\Prospect;
use App\Support\Prospecting;
use Illuminate\Support\Str;

/**
 * Prospects from a CSV file (a commercial directory, a trade-fair list, the team's own research). The source must be named.
 * Duplicates and firms already in the CRM are skipped; e-mail addresses of persons are not kept (brief §15).
 */
class CsvImport
{
    public const MAX_ROWS = 2000;

    /** column header (ascii, lower case) => attribute */
    public const COLUMNS = [
        'denumire' => 'name', 'nume' => 'name', 'firma' => 'name', 'name' => 'name', 'company' => 'name',
        'categorie' => 'category', 'category' => 'category', 'tara' => 'country', 'country' => 'country',
        'judet' => 'county', 'county' => 'county', 'regiune' => 'county', 'region' => 'county',
        'localitate' => 'city', 'oras' => 'city', 'city' => 'city', 'adresa' => 'address', 'address' => 'address',
        'site' => 'website', 'website' => 'website', 'web' => 'website', 'telefon' => 'phone', 'phone' => 'phone',
        'email' => 'email', 'e mail' => 'email', 'cui' => 'cui', 'cif' => 'cui', 'vat' => 'cui',
        'domeniu' => 'activity', 'activitate' => 'activity', 'activity' => 'activity', 'caen' => 'caen',
        'dimensiune' => 'size', 'size' => 'size', 'motiv' => 'reason', 'reason' => 'reason', 'link sursa' => 'source_url', 'source url' => 'source_url',
    ];

    /** @return array{added: int, duplicates: int, in_crm: int, invalid: int, emails_dropped: int, errors: array<int, string>} */
    public function import(string $path, array $o): array
    {
        $out = ['added' => 0, 'duplicates' => 0, 'in_crm' => 0, 'invalid' => 0, 'emails_dropped' => 0, 'errors' => []];
        $fh = fopen($path, 'r');
        $first = (string) fgets($fh);
        $first = preg_replace('/^\xEF\xBB\xBF/', '', $first);
        $delim = substr_count($first, ';') > substr_count($first, ',') ? ';' : (substr_count($first, "\t") > substr_count($first, ',') ? "\t" : ',');
        $map = [];
        foreach (str_getcsv($first, $delim) as $i => $h) {
            $k = Prospecting::key((string) $h);
            if (isset(self::COLUMNS[$k])) {
                $map[$i] = self::COLUMNS[$k];
            }
        }
        if (! in_array('name', $map, true)) {
            fclose($fh);
            $out['errors'][] = 'Fișierul nu are coloana „denumire” (sau „name”).';

            return $out;
        }
        $categories = collect(Prospecting::CATEGORIES)->mapWithKeys(fn ($c, $k) => [Prospecting::key($c['label']) => $k, $k => $k]);
        $sizes = collect(Prospecting::SIZES)->mapWithKeys(fn ($l, $k) => [$k => $k, Prospecting::key(Str::before($l, ' (')) => $k]);
        $dedupe = new Dedupe;
        $line = 1;
        while (($row = fgetcsv($fh, 0, $delim)) !== false) {
            $line++;
            if ($line > self::MAX_ROWS + 1) {
                $out['errors'][] = 'S-au citit primele '.self::MAX_ROWS.' de rânduri; restul fișierului a fost ignorat.';
                break;
            }
            $a = [];
            foreach ($map as $i => $attr) {
                $v = trim((string) ($row[$i] ?? ''));
                if ($v !== '' && ! isset($a[$attr])) {
                    $a[$attr] = $v;
                }
            }
            if (blank($a['name'] ?? null)) {
                if (array_filter($row, fn ($v) => trim((string) $v) !== '')) {
                    $out['invalid']++;
                }

                continue;
            }
            $a['category'] = $categories[Prospecting::key($a['category'] ?? '')] ?? $o['category'];
            $a['size'] = isset($a['size']) ? ($sizes[Prospecting::key($a['size'])] ?? null) : null;
            $a['country'] = strtoupper(substr($a['country'] ?? ($o['country'] ?? 'RO'), 0, 2));
            if (isset($a['email']) && (! filter_var($a['email'], FILTER_VALIDATE_EMAIL) || ! Prospecting::isRoleEmail($a['email']))) {
                unset($a['email']);
                $out['emails_dropped']++;
            }
            if (isset($a['website']) && ! Prospecting::domainOf($a['website'])) {
                $a['website'] = null;
            }
            foreach (['name' => 190, 'city' => 96, 'county' => 64, 'address' => 255, 'website' => 255, 'phone' => 40, 'activity' => 190, 'caen' => 8, 'source_url' => 500] as $f => $len) {
                if (isset($a[$f])) {
                    $a[$f] = Str::limit($a[$f], $len, '');
                }
            }
            $known = $dedupe->find($a);
            if ($known['company']) {
                $out['in_crm']++;

                continue;
            }
            if ($known['prospect']) {
                $out['duplicates']++;

                continue;
            }
            $p = Prospect::create($a + ['source' => $o['source'] ?? 'csv', 'source_note' => Str::limit((string) $o['source_note'], 190, ''),
                'status' => 'new', 'created_by' => auth()->id(), 'assigned_to' => $o['assigned_to'] ?? null]);
            $p->log('imported_file', 'Importată din fișier ('.$p->source_note.').');
            if (! empty($o['list_id'])) {
                $p->lists()->syncWithoutDetaching([$o['list_id'] => ['added_by' => auth()->id(), 'created_at' => now()]]);
            }
            $out['added']++;
        }
        fclose($fh);

        return $out;
    }
}
