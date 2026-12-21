<?php

namespace App\Support;

/**
 * Messages that are almost surely spam even when a person typed them (SEO and link offers, foreign-script mass mail).
 * They are not refused: they arrive in CRM › Solicitări › Spam, without e-mails to the office or to the sender,
 * so a real request caught by mistake can still be found and moved back.
 */
class SpamFilter
{
    /** @param array<string, mixed> $data */
    public static function reason(array $data): ?string
    {
        $text = trim(implode("\n", array_filter([
            $data['message'] ?? null, $data['details'] ?? null, $data['dimensions'] ?? null,
        ], 'is_string')));
        $who = trim(implode(' ', array_filter([$data['name'] ?? null, $data['company'] ?? null], 'is_string')));

        $links = '~(https?://|www\.|\b[a-z0-9-]+\.(com|net|org|info|biz|xyz|top|ru|io|co)\b)~i';
        if ($who !== '' && preg_match($links, $who)) {
            return 'adresă de site în nume sau firmă';
        }
        if (preg_match_all('~(https?://|www\.)~i', $text) >= 2) {
            return 'mai multe linkuri în mesaj';
        }
        if (preg_match('/[\p{Cyrillic}\p{Han}\p{Hangul}\p{Hiragana}\p{Katakana}\p{Arabic}\p{Thai}]/u', $text.' '.$who)) {
            return 'scris cu alt alfabet decât cel latin';
        }
        if (preg_match('~\b(seo|backlinks?|guest post|crypto|bitcoin|casino|viagra|loan offer|web ?design services|rank (your|on) google|first page of google)\b~i', $text)) {
            return 'ofertă de servicii SEO / reclamă';
        }

        return null;
    }
}
