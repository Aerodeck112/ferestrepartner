<?php

namespace App\Support;

use App\Models\Prospect;

/**
 * Opportunity score 0–100: a rule-based estimate, not a prediction. Every point comes with its reason so the team can
 * see why a firm ranks where it does and correct the data behind it (category, place, size, project types, checks).
 */
class ProspectScore
{
    /** @return array{0: int, 1: array<int, array{points: int, text: string}>} */
    public static function compute(Prospect $p): array
    {
        $r = [];
        $add = function (int $points, string $text) use (&$r) {
            $r[] = ['points' => $points, 'text' => $text];
        };

        if ($p->business_status === 'CLOSED_PERMANENTLY' || $p->registry_status === 'inactive') {
            $add(0, $p->registry_status === 'inactive' ? 'Firma apare inactivă la ANAF.' : 'Google o arată închisă definitiv.');

            return [0, $r];
        }

        $cat = Prospecting::CATEGORIES[$p->category] ?? null;
        $add($cat['weight'] ?? 10, 'Categorie: '.($cat['label'] ?? 'necunoscută').'.');

        $counties = Prospecting::counties();
        $local = collect($counties)->filter(fn ($c) => ($c['coverage'] ?? null) === 'local');
        $regions = $local->pluck('region')->filter()->unique()->all();
        if ($p->country !== 'RO') {
            $add(8, 'Proiecte în străinătate ('.Configurator::countryName($p->country, 'ro').').');
        } elseif ($p->county && $local->has($p->county)) {
            $add(25, 'În zona deservită direct (jud. '.$p->county.').');
        } elseif ($p->county && isset($counties[$p->county]) && in_array($counties[$p->county]['region'], $regions, true)) {
            $add(18, 'În aceeași regiune cu zona deservită ('.$counties[$p->county]['region'].').');
        } elseif ($p->county) {
            $add(12, 'În România, în afara zonei deservite direct (jud. '.$p->county.').');
        } else {
            $add(0, 'Județul nu este cunoscut.');
        }

        $sizePoints = ['large' => 20, 'medium' => 16, 'small' => 10, 'micro' => 5][$p->size] ?? 0;
        $add($sizePoints, $p->size ? 'Dimensiune: '.Prospecting::SIZES[$p->size].'.' : 'Dimensiunea nu este cunoscută.');

        $types = array_values(array_intersect((array) $p->project_types, array_keys(Prospecting::PROJECT_TYPES)));
        if ($types) {
            $add(min(12, count($types) * 4), 'Tipuri de proiecte: '.implode(', ', array_map(fn ($t) => mb_strtolower(Prospecting::PROJECT_TYPES[$t]), $types)).'.');
        }

        if ($p->domain) {
            $add(8, 'Are site propriu ('.$p->domain.').');
        }
        if ($p->phone || $p->email) {
            $add(5, 'Are date publice de contact ale firmei.');
        }
        if ($p->registry_status === 'active') {
            $add(5, 'Activă la ANAF.');
        }
        if ($p->business_status === 'CLOSED_TEMPORARILY') {
            $add(-10, 'Google o arată închisă temporar.');
        }

        return [max(0, min(100, array_sum(array_column($r, 'points')))), $r];
    }

    public static function relevance(?int $score): ?string
    {
        return $score === null ? null : ($score >= 65 ? 'high' : ($score >= 40 ? 'medium' : 'low'));
    }
}
