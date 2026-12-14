<?php

declare(strict_types=1);

namespace App\Domain\Work\Support;

use App\Domain\Work\Enums\MissingHoursNoticeKind;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/** D-100: the claim that makes the two jobs safe to run twice. The unique key of the table decides who sends. */
final class MissingHoursNotices
{
    /**
     * True for exactly one caller per person, kind and period: the one whose insert created the row. Only the unique
     * key counts as "already claimed"; `INSERT IGNORE` would also hide a CHECK or foreign key failure as a duplicate.
     */
    public static function claim(int $userId, MissingHoursNoticeKind $kind, CarbonImmutable $period): bool
    {
        try {
            DB::table('missing_hours_notices')->insert([
                'user_id' => $userId,
                'kind' => $kind->value,
                'period' => $period->toDateString(),
            ]);
        } catch (UniqueConstraintViolationException) {
            return false;
        }

        return true;
    }

    /** Gives a claim back when the message could not be sent, so the next run tries that person again. */
    public static function release(int $userId, MissingHoursNoticeKind $kind, CarbonImmutable $period): void
    {
        DB::table('missing_hours_notices')
            ->where('user_id', $userId)
            ->where('kind', $kind->value)
            ->whereDate('period', $period->toDateString())
            ->delete();
    }
}
