<?php

namespace App\Jobs;

use App\Models\AiSuggestion;
use App\Services\Ai\ContentWriter;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** One AI request per suggestion, run by the minute worker (cron); the result waits in „Sugestii AI” for a person. */
class GenerateAiSuggestion implements ShouldQueue
{
    use Queueable;

    public int $timeout = 240;

    public int $tries = 1;

    public function __construct(public int $suggestionId) {}

    public function handle(ContentWriter $writer): void
    {
        if ($s = AiSuggestion::find($this->suggestionId)) {
            $writer->generate($s);
        }
    }

    public function failed(?\Throwable $e): void
    {
        AiSuggestion::whereKey($this->suggestionId)->where('status', 'queued')
            ->update(['status' => 'failed', 'error' => 'Generarea a fost întreruptă (timp depășit). Încearcă din nou.']);
    }
}
