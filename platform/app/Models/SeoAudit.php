<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SeoAudit extends Model
{
    protected $fillable = ['url', 'url_hash', 'locale', 'subject_type', 'subject_id', 'label', 'status', 'score', 'critical', 'warnings',
        'notices', 'title', 'description', 'indexable', 'words', 'inbound', 'issues', 'checked_at'];

    protected $casts = ['issues' => 'array', 'indexable' => 'bool', 'checked_at' => 'datetime'];

    public const LEVELS = ['critical' => 'Critică', 'warning' => 'Importantă', 'notice' => 'Recomandare', 'info' => 'Sugestie editorială (nu scade scorul)'];

    /** Issue types shown as filters / summary (brief §18 list). */
    public const CODES = [
        'status' => 'Pagina nu răspunde corect',
        'title_missing' => 'Titlu lipsă',
        'title_length' => 'Lungimea titlului',
        'title_duplicate' => 'Titlu duplicat',
        'description_missing' => 'Descriere lipsă',
        'description_length' => 'Lungimea descrierii',
        'description_duplicate' => 'Descriere duplicată',
        'h1' => 'Titlul principal (H1)',
        'headings' => 'Ierarhia titlurilor',
        'images_alt' => 'Imagini fără text alternativ',
        'images_alt_filename' => 'Text alternativ nerelevant',
        'images_size' => 'Imagini fără dimensiuni',
        'links_broken' => 'Linkuri defecte',
        'links_redirect' => 'Linkuri prin redirecționare',
        'canonical' => 'Probleme canonical',
        'hreflang' => 'Probleme hreflang',
        'duplicate_content' => 'Conținut duplicat',
        'thin_content' => 'Conținut puțin',
        'orphan' => 'Fără linkuri interne către pagină',
        'open_graph' => 'Partajare social media',
        'structured_data' => 'Date structurate',
        'noindex' => 'Exclusă din Google',
    ];

    public function issuesOf(string $level): array
    {
        return array_values(array_filter($this->issues ?? [], fn ($i) => $i['level'] === $level));
    }
}
