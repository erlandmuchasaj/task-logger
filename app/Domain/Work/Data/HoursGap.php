<?php

declare(strict_types=1);

namespace App\Domain\Work\Data;

use Carbon\CarbonImmutable;

/** D-100: one working day on which a person logged less than they are expected to. Minutes, never a decimal. */
final class HoursGap
{
    public int $missingMinutes {
        get => $this->expectedMinutes - $this->loggedMinutes;
    }

    public function __construct(
        public readonly CarbonImmutable $date,
        public readonly int $expectedMinutes,
        public readonly int $loggedMinutes,
    ) {}
}
