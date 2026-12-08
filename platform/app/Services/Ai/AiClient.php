<?php

namespace App\Services\Ai;

use App\Models\AiUsage;
use App\Support\AiSettings;

/**
 * Entry point for every AI call in the platform: picks the configured provider, refuses when there is no key or the
 * monthly budget is used up, and logs tokens + estimated cost of each request in ai_usage (also failed ones).
 */
class AiClient
{
    public const DRIVERS = [
        'anthropic' => AnthropicDriver::class,
        'openai' => OpenAiDriver::class,
        'gemini' => GeminiDriver::class,
    ];

    public static function send(string $feature, AiRequest $request, ?callable $onTool = null, ?int $conversationId = null): AiReply
    {
        $provider = AiSettings::provider();
        $model = AiSettings::model($provider);
        $key = AiSettings::key($provider);
        if (blank($model) || blank($key)) {
            throw new AiUnavailable('not_configured');
        }
        if (AiSettings::overBudget()) {
            throw new AiUnavailable('budget');
        }

        $started = hrtime(true);
        try {
            $reply = app(self::DRIVERS[$provider])->send($request, $model, $key, $onTool);
        } catch (\Throwable $e) {
            $msg = $e instanceof AiFailed ? $e->getMessage() : class_basename($e).': '.$e->getMessage();
            AiUsage::create(['feature' => $feature, 'provider' => $provider, 'model' => $model, 'ai_conversation_id' => $conversationId,
                'ok' => false, 'error' => mb_substr(str_replace($key, '***', $msg), 0, 300), 'latency_ms' => (int) ((hrtime(true) - $started) / 1e6)]);
            throw $e instanceof AiFailed ? $e : new AiFailed($msg, 0, $e);
        }

        AiUsage::create([
            'feature' => $feature, 'provider' => $provider, 'model' => mb_substr((string) ($reply->model ?? $model), 0, 80),
            'ai_conversation_id' => $conversationId,
            'input_tokens' => $reply->usage['input'], 'output_tokens' => $reply->usage['output'],
            'cache_read_tokens' => $reply->usage['cache_read'], 'cache_write_tokens' => $reply->usage['cache_write'],
            'cost' => self::cost($provider, $model, $reply->usage), 'latency_ms' => (int) ((hrtime(true) - $started) / 1e6),
        ]);

        return $reply;
    }

    /**
     * Estimated USD cost from the prices of the configured model (USD / 1M tokens). Cache writes are counted at
     * 1.25 × the input price (5-minute cache). Null when the administrator has not entered the model's price.
     */
    public static function cost(string $provider, ?string $model, array $usage): ?float
    {
        $p = AiSettings::prices($provider, $model);
        if ($p['in'] === null || $p['out'] === null) {
            return null;
        }

        return round(($usage['input'] * $p['in'] + $usage['output'] * $p['out'] + $usage['cache_read'] * ($p['cache_read'] ?? $p['in'])
            + $usage['cache_write'] * $p['in'] * 1.25) / 1_000_000, 5);
    }
}
