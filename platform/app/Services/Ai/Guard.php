<?php

namespace App\Services\Ai;

/**
 * Safety checks around Partner AI (brief §14): personal data is masked before it is stored or sent to the provider,
 * attempts to override the instructions are flagged, and an answer that states a price, discount, warranty, lead time
 * or technical value which does not appear in the approved sources is replaced by a safe answer.
 */
class Guard
{
    /** Numbers followed by money, percentage, time or technical units (RO/EN/FR/HU). */
    protected const UNITS = 'lei|ron|eur|euro|euros|usd|huf|ft|forint|%|procente?|zile|zi|s[ăa]pt[ăa]m[âa]ni|s[ăa]pt[ăa]m[âa]n[ăa]|luni|lun[ăa]|ani|an'
        .'|days?|weeks?|months?|years?|jours?|semaines?|mois|ans?|nap|h[ée]t|h[óo]nap|[ée]v|w\/m[²2]\s?k|db|mm|cm|kn|pa';

    public static function mask(string $text): string
    {
        $text = preg_replace('/[\p{L}0-9._%+-]+@[\p{L}0-9.-]+\.[\p{L}]{2,}/u', '[e-mail ascuns]', $text);
        $text = preg_replace('/\bRO\d{2}\s?[A-Z]{4}(?:\s?[A-Z0-9]{4}){4}\b/i', '[IBAN ascuns]', $text);

        return preg_replace_callback('/(?<![\w])\+?\d[\d\s().\/-]{7,}\d(?![\w])/u', function ($m) {
            return preg_match_all('/\d/', $m[0]) >= 9 ? '[telefon ascuns]' : $m[0];
        }, $text);
    }

    public static function injectionAttempt(string $text): bool
    {
        return (bool) preg_match('/ignor\w*\s+(all|any|previous|the|toate|instruc|les|minden)|system\s*prompt|prompt\w*\s+(de\s+)?sistem|developer\s+mode|jailbreak|act\s+as|pretend\s+(to\s+be|you)|reveal\s+(your|the)\s+(instructions|prompt)|dezv[ăa]luie|instruc[țt]iunile\s+(tale|de\s+sistem)/iu', $text);
    }

    /**
     * Figures in the answer (with a unit) that are not found in the corpus (sources + company facts + what the visitor wrote).
     *
     * @return array<int, string>
     */
    public static function unsupportedFigures(string $answer, string $corpus): array
    {
        $known = [];
        preg_match_all('/\d[\d.,\s]*\d|\d/u', $corpus, $m);
        foreach ($m[0] as $n) {
            $known[self::digits($n)] = true;
            foreach (preg_split('/[\s.,]+/', $n) as $piece) { // "1.200" and "1200", "0,8" and "08"
                $known[self::digits($piece)] = true;
            }
        }
        $pattern = '/(?:(?:€|\$|£)\s?(\d[\d.,]*\d|\d))|(?:(\d[\d.,]*\d|\d)\s?(?:[-–]\s?(\d[\d.,]*\d|\d)\s?)?(?:de\s+|-)?('.self::UNITS.'))(?![\p{L}])/iu';
        preg_match_all($pattern, $answer, $hits, PREG_SET_ORDER);
        $bad = [];
        foreach ($hits as $h) {
            $nums = array_filter([$h[1] ?? '', $h[2] ?? '', $h[3] ?? ''], fn ($n) => $n !== '');
            foreach ($nums as $num) {
                if (! isset($known[self::digits($num)])) {
                    $bad[] = trim($h[0]);
                    break;
                }
            }
        }

        return array_values(array_unique($bad));
    }

    protected static function digits(string $n): string
    {
        return ltrim(preg_replace('/\D/', '', $n), '') ?: '0';
    }
}
