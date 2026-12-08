<?php

namespace App\Services\Ai;

/** A provider-neutral request: a stable system prompt, alternating user/assistant turns and optional tools. */
final class AiRequest
{
    /**
     * @param  array<int, array{role: string, text: string}>  $messages
     * @param  array<int, array{name: string, description: string, schema: array}>  $tools
     */
    public function __construct(
        public string $system,
        public array $messages,
        public array $tools = [],
        public int $maxTokens = 4096,
    ) {
        // providers want alternating turns that start with the user: merge neighbours with the same role
        $out = [];
        foreach ($messages as $m) {
            $role = $m['role'] === 'assistant' ? 'assistant' : 'user';
            if ($out && end($out)['role'] === $role) {
                $out[array_key_last($out)]['text'] .= "\n\n".$m['text'];
            } elseif ($out || $role === 'user') {
                $out[] = ['role' => $role, 'text' => (string) $m['text']];
            }
        }
        $this->messages = $out;
    }
}
