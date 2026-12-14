<?php

declare(strict_types=1);

namespace App\Domain\Work\Support;

use App\Domain\Work\Enums\MissingHoursNoticeKind;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** D-100: the claim that makes the two jobs safe to run twice. The unique key of the table decides who sends. */
final class MissingHoursNotices
{
    /** True for exactly one caller per person, kind and period: the one whose insert created the row. */
    public static function claim(int $userId, MissingHoursNoticeKind $kind, CarbonImmutable $period): bool
    {
        return DB::table('missing_hours_notices')->insertOrIgnore([
            'user_id' => $userId,
            'kind' => $kind->value,
            'period' => $period->toDateString(),
        ]) === 1;
    }
}
