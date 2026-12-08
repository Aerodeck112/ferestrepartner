<?php

namespace App\Services\Ai;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/** OpenAI Chat Completions (POST /v1/chat/completions) with function tools. */
class OpenAiDriver implements Driver
{
    public function send(AiRequest $request, string $model, string $key, ?callable $onTool = null): AiReply
    {
        $body = ['model' => $model, 'max_completion_tokens' => $request->maxTokens];
        if ($request->tools) {
            $body['tools'] = array_map(fn ($t) => ['type' => 'function', 'function' => [
                'name' => $t['name'], 'description' => $t['description'], 'parameters' => $t['schema'],
            ]], $request->tools);
        }
        $messages = [['role' => 'system', 'content' => $request->system]];
        foreach ($request->messages as $m) {
            $messages[] = ['role' => $m['role'], 'content' => $m['text']];
        }

        $reply = new AiReply;
        for ($round = 0; $round < 3; $round++) {
            $res = Http::withToken($key)->timeout(config('ai.timeout'))->acceptJson()
                ->retry(2, 800, fn ($e) => $e instanceof ConnectionException
                    || in_array(optional($e->response ?? null)->status(), [429, 500, 502, 503], true), throw: false)
                ->post(config('ai.providers.openai.endpoint'), $body + ['messages' => $messages]);
            if (! $res->successful()) {
                throw new AiFailed('OpenAI '.$res->status().': '.mb_substr((string) ($res->json('error.message') ?? $res->body()), 0, 200));
            }
            $reply->addUsage((int) $res->json('usage.prompt_tokens', 0), (int) $res->json('usage.completion_tokens', 0));
            $reply->model = $res->json('model') ?? $model;
            $msg = (array) $res->json('choices.0.message');
            $reply->stop = $res->json('choices.0.finish_reason');
            if (filled($msg['content'] ?? null)) {
                $reply->text = trim($reply->text."\n\n".$msg['content']);
            }
            if (filled($msg['refusal'] ?? null) || $reply->stop === 'content_filter') {
                $reply->refused = true;
                break;
            }
            $calls = (array) ($msg['tool_calls'] ?? []);
            foreach ($calls as $c) {
                $reply->toolCalls[] = ['name' => $c['function']['name'] ?? '', 'input' => (array) json_decode($c['function']['arguments'] ?? '{}', true)];
            }
            if (! $calls || ! $onTool || $round === 2) {
                break;
            }
            $messages[] = $msg;
            foreach ($calls as $c) {
                $messages[] = ['role' => 'tool', 'tool_call_id' => $c['id'],
                    'content' => (string) $onTool($c['function']['name'] ?? '', (array) json_decode($c['function']['arguments'] ?? '{}', true))];
            }
        }

        return $reply;
    }
}
