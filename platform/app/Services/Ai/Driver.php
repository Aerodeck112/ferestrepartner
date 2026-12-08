<?php

namespace App\Services\Ai;

interface Driver
{
    /**
     * Sends the request; when the model asks for a tool and $onTool is given, the tool result is sent back
     * (at most two rounds) so the model can finish its answer.
     *
     * @param  callable(string $name, array $input): string|null  $onTool
     */
    public function send(AiRequest $request, string $model, string $key, ?callable $onTool = null): AiReply;
}
