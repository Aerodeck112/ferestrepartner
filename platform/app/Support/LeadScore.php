<?php

namespace App\Support;

use App\Models\Lead;

/**
 * Lead score 0..100 — a transparent rule of thumb to sort the queue, not a prediction.
 * Every point comes with its reason (shown in the CRM), so the team can see why a lead ranks where it does.
 * Only facts the visitor or the team entered are used.
 */
class LeadScore
{
    public const B2B = ['company', 'builder', 'architect', 'developer', 'distributor', 'international'];

    /** @return array{0:int,1:array<int,array{0:int,1:string}>} */
    public static function compute(Lead $l): array
    {
        $r = [];
        $add = function (int $pts, string $why) use (&$r) {
            $r[] = [$pts, $why];
        };

        match ($l->type) {
            'configurator' => $add(20, 'Proiect detaliat în configurator'),
            'quote' => $add(15, 'Cerere de ofertă'),
            default => in_array($l->subject, ['products', 'measure_install'], true) ? $add(10, 'Întrebare despre produse / măsurători') : $add(5, 'Mesaj de contact'),
        };

        $pieces = $l->type === 'configurator' ? (int) collect($l->items ?? [])->sum('qty') : (int) $l->openings;
        if ($pieces >= 10) {
            $add(15, "$pieces elemente");
        } elseif ($pieces >= 3) {
            $add(10, "$pieces elemente");
        } elseif ($pieces >= 1) {
            $add(5, $pieces === 1 ? 'un element' : "$pieces elemente");
        }

        if (in_array($l->client_type, self::B2B, true) || filled($l->company)) {
            $add(15, 'Client firmă / profesionist');
        }

        match ($l->timeline) {
            'asap' => $add(15, 'Are nevoie cât mai repede'),
            'm1_3' => $add(10, 'Termen 1–3 luni'),
            'm3_6' => $add(5, 'Termen 3–6 luni'),
            default => null,
        };
        match ($l->project_stage) {
            'ready', 'construction' => $add(10, 'Proiect gata de execuție / în construcție'),
            'permit' => $add(5, 'Proiect în autorizare'),
            default => null,
        };
        match ($l->budget) {
            '50_150k', 'over_150k' => $add(10, 'Buget declarat peste 50.000 €'),
            '15_50k' => $add(5, 'Buget declarat 15.000–50.000 €'),
            default => null,
        };
        if ($l->project_type === 'replacement') {
            $add(5, 'Înlocuire (decizie apropiată)');
        }
        if (filled($l->phone)) {
            $add(5, 'A lăsat telefon');
        }
        if (in_array('installation', (array) $l->services, true) || in_array('measurements', (array) $l->services, true)) {
            $add(5, 'Vrea măsurători / montaj');
        }
        if ($l->exists && $l->files()->exists()) {
            $add(5, 'A trimis planuri / fișiere');
        }
        if (filled($l->county) && preg_match('/mure[sș]/iu', $l->county) || preg_match('/t[aâ]rgu\\s*mure[sș]/iu', (string) $l->city)) {
            $add(5, 'Județul Mureș (zona de lucru)');
        }
        $v = (float) $l->estimated_value;
        if ($v >= 50000) {
            $add(10, 'Valoare estimată ≥ 50.000 lei');
        } elseif ($v >= 20000) {
            $add(5, 'Valoare estimată ≥ 20.000 lei');
        }

        return [min(100, array_sum(array_column($r, 0))), $r];
    }

    public static function color(?int $score): string
    {
        return match (true) { $score === null => 'gray', $score >= 60 => 'success', $score >= 35 => 'warning', default => 'gray' };
    }
}
