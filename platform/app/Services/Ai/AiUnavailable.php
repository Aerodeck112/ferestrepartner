<?php

namespace App\Services\Ai;

/** The AI is not usable right now: not configured, switched off, over budget or over a limit. Nothing was sent. */
class AiUnavailable extends \RuntimeException {}
