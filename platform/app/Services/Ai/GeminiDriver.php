<?php

namespace App\Services\Ai;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/** Google Gemini (models/{model}:generateContent) with function declarations. */
class GeminiDriver implements Driver
{
    public function send(AiRequest $request, string $model, string $key, ?callable $onTool = null): AiReply
    {
        $body = [
            'systemInstruction' => ['parts' => [['text' => $request->system]]],
            'generationConfig' => ['maxOutputTokens' => $request->maxTokens],
        ];
        if ($request->tools) {
            $body['tools'] = [['functionDeclarations' => array_map(fn ($t) => [
                'name' => $t['name'], 'description' => $t['description'], 'parameters' => self::schema($t['schema']),
            ], $request->tools)]];
        }
        $contents = array_map(fn ($m) => ['role' => $m['role'] === 'assistant' ? 'model' : 'user', 'parts' => [['text' => $m['text']]]], $request->messages);
        $url = str_replace('{model}', rawurlencode($model), config('ai.providers.gemini.endpoint'));

        $reply = new AiReply;
        for ($round = 0; $round < 3; $round++) {
            $res = Http::withHeaders(['x-goog-api-key' => $key])->timeout(config('ai.timeout'))->acceptJson()
                ->retry(2, 800, fn ($e) => $e instanceof ConnectionException
                    || in_array(optional($e->response ?? null)->status(), [429, 500, 502, 503], true), throw: false)
                ->post($url, $body + ['contents' => $contents]);
            if (! $res->successful()) {
                throw new AiFailed('Gemini '.$res->status().': '.mb_substr((string) ($res->json('error.message') ?? $res->body()), 0, 200));
            }
            $reply->addUsage((int) $res->json('usageMetadata.promptTokenCount', 0),
                (int) $res->json('usageMetadata.candidatesTokenCount', 0) + (int) $res->json('usageMetadata.thoughtsTokenCount', 0));
            $reply->model = $res->json('modelVersion') ?? $model;
            $reply->stop = $res->json('candidates.0.finishReason');
            if ($res->json('promptFeedback.blockReason') || in_array($reply->stop, ['SAFETY', 'PROHIBITED_CONTENT', 'BLOCKLIST', 'SPII'], true)) {
                $reply->refused = true;
                break;
            }
            $parts = (array) $res->json('candidates.0.content.parts');
            $calls = [];
            foreach ($parts as $p) {
                if (isset($p['text']) && empty($p['thought'])) {
                    $reply->text = trim($reply->text."\n\n".$p['text']);
                } elseif (isset($p['functionCall'])) {
                    $calls[] = $p['functionCall'];
                    $reply->toolCalls[] = ['name' => $p['functionCall']['name'] ?? '', 'input' => (array) ($p['functionCall']['args'] ?? [])];
                }
            }
            if (! $calls || ! $onTool || $round === 2) {
                break;
            }
            $contents[] = ['role' => 'model', 'parts' => $parts];
            $contents[] = ['role' => 'user', 'parts' => array_map(fn ($c) => ['functionResponse' => [
                'name' => $c['name'] ?? '', 'response' => ['result' => (string) $onTool($c['name'] ?? '', (array) ($c['args'] ?? []))],
            ]], $calls)];
        }

        return $reply;
    }

    /** Gemini accepts an OpenAPI subset: drop keys it rejects. */
    public static function schema(array $s): array
    {
        unset($s['additionalProperties'], $s['$schema']);
        foreach (['properties'] as $k) {
            if (isset($s[$k])) {
                $s[$k] = array_map(fn ($p) => is_array($p) ? self::schema($p) : $p, $s[$k]);
            }
        }
        if (isset($s['items']) && is_array($s['items'])) {
            $s['items'] = self::schema($s['items']);
        }

        return $s;
    }
}
