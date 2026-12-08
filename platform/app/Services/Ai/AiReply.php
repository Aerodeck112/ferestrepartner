<?php

namespace App\Services\Ai;

final class AiReply
{
    public string $text = '';

    /** @var array<int, array{name: string, input: array}> */
    public array $toolCalls = [];

    public array $usage = ['input' => 0, 'output' => 0, 'cache_read' => 0, 'cache_write' => 0];

    public ?string $model = null;

    public ?string $stop = null;

    /** The provider declined to answer (safety policy). */
    public bool $refused = false;

    public function addUsage(int $in, int $out, int $cacheRead = 0, int $cacheWrite = 0): void
    {
        $this->usage['input'] += $in;
        $this->usage['output'] += $out;
        $this->usage['cache_read'] += $cacheRead;
        $this->usage['cache_write'] += $cacheWrite;
    }
}
