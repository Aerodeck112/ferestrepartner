<?php

namespace App\Support;

/** Keeps the page outline valid while blocks render: the page title is the only H1 and no level is skipped. */
final class HeadingLevels
{
    public function __construct(private int $prev = 1) {}

    public function next(int|string|null $wanted): int
    {
        return $this->prev = min(max((int) ($wanted ?? 2), 2), 4, $this->prev + 1);
    }

    /** The level a heading would get, without moving on (cards share one level). */
    public function peek(int|string|null $wanted): int
    {
        return min(max((int) ($wanted ?? 2), 2), 4, $this->prev + 1);
    }
}
