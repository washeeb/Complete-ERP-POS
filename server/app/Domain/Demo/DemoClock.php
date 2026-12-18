<?php

namespace App\Domain\Demo;

use Carbon\Carbon;
use Carbon\CarbonImmutable;

/** The sales demo's clock and dice: every record carries the day it belongs to, and every build comes out the same. */
final class DemoClock
{
    public function __construct(private int $seed = 7) {}

    public static function at(CarbonImmutable $when): void
    {
        Carbon::setTestNow($when->toMutable());
        CarbonImmutable::setTestNow($when);
    }

    public static function release(): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();
    }

    /** 0 up to (not including) 1; repeatable from one build to the next. */
    public function rand(): float
    {
        $this->seed = ($this->seed * 1103515245 + 12345) % 2147483648;

        return $this->seed / 2147483648;
    }

    public function between(int $low, int $high): int
    {
        return $low + (int) ($this->rand() * ($high - $low + 1));
    }
}
