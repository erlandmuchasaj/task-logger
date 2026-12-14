<?php

declare(strict_types=1);

namespace App\Domain\Work\Enums;

use Filament\Support\Contracts\HasLabel;

/** D-100: what a row of `missing_hours_notices` stands for. */
enum MissingHoursNoticeKind: string implements HasLabel
{
    case Day = 'day';
    case Week = 'week';

    public function getLabel(): string
    {
        return match ($this) {
            self::Day => 'Day',
            self::Week => 'Week',
        };
    }
}
