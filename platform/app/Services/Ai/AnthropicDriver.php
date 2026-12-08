<?php

namespace App\Services\Ai;

use App\Support\AiSettings;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Claude through the Messages API (POST /v1/messages). The system prompt is marked for prompt caching, so the
 * stable instructions are billed at the cache-read price on later messages. Thinking is left adaptive (the model
 * default); effort comes from the settings. On models that support it, a policy refusal is retried server-side
 * on a fallback model chosen by Anthropic ("fallbacks": "default").
 */
class AnthropicDriver implements Driver
{
    public function send(AiRequest $request, string $model, string $key, ?callable $onTool = null): AiReply
    {
        $cfg = config('ai.providers.anthropic');
        $headers = ['x-api-key' => $key, 'anthropic-version' => $cfg['version']];
        $body = [
            'model' => $model,
            'max_tokens' => $request->maxTokens,
            'system' => [['type' => 'text', 'text' => $request->system, 'cache_control' => ['type' => 'ephemeral']]],
        ];
        if (isset($cfg['models'][$model])) { // effort is sent only to the models listed in config/ai.php
            $body['output_config'] = ['effort' => AiSettings::get('effort') ?: 'low'];
        }
        if ($cfg['models'][$model]['fallbacks'] ?? false) {
            $headers['anthropic-beta'] = 'server-side-fallback-2026-07-01';
            $body['fallbacks'] = 'default';
        }
        if ($request->tools) {
            $body['tools'] = array_map(fn ($t) => ['name' => $t['name'], 'description' => $t['description'], 'input_schema' => $t['schema']], $request->tools);
        }
        $messages = array_map(fn ($m) => ['role' => $m['role'], 'content' => $m['text']], $request->messages);

        $reply = new AiReply;
        for ($round = 0; $round < 3; $round++) {
            $res = Http::withHeaders($headers)->timeout(config('ai.timeout'))->acceptJson()
                ->retry(2, 800, fn ($e) => $e instanceof ConnectionException
                    || in_array(optional($e->response ?? null)->status(), [429, 500, 502, 503, 529], true), throw: false)
                ->post($cfg['endpoint'], $body + ['messages' => $messages]);
            if (! $res->successful()) {
                throw new AiFailed('Anthropic '.$res->status().': '.mb_substr((string) ($res->json('error.message') ?? $res->body()), 0, 200));
            }
            $u = (array) $res->json('usage');
            $reply->addUsage((int) ($u['input_tokens'] ?? 0), (int) ($u['output_tokens'] ?? 0),
                (int) ($u['cache_read_input_tokens'] ?? 0), (int) ($u['cache_creation_input_tokens'] ?? 0));
            $reply->model = $res->json('model') ?? $model;
            $reply->stop = $res->json('stop_reason');
            $content = (array) $res->json('content');
            $calls = [];
            foreach ($content as $block) {
                if (($block['type'] ?? null) === 'text') {
                    $reply->text = trim($reply->text."\n\n".$block['text']);
                } elseif (($block['type'] ?? null) === 'tool_use') {
                    $calls[] = $block;
                    $reply->toolCalls[] = ['name' => $block['name'], 'input' => (array) ($block['input'] ?? [])];
                }
            }
            if ($reply->stop === 'refusal') {
                $reply->refused = true;
                break;
            }
            if ($reply->stop !== 'tool_use' || ! $onTool || ! $calls || $round === 2) {
                break;
            }
            // the assistant turn goes back unchanged (thinking blocks included), followed by all tool results in one user turn
            $messages[] = ['role' => 'assistant', 'content' => $content];
            $messages[] = ['role' => 'user', 'content' => array_map(fn ($c) => [
                'type' => 'tool_result', 'tool_use_id' => $c['id'], 'content' => (string) $onTool($c['name'], (array) ($c['input'] ?? [])),
            ], $calls)];
        }

        return $reply;
    }
}
