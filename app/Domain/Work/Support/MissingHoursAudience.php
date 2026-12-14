<?php

declare(strict_types=1);

namespace App\Domain\Work\Support;

use App\Domain\Identity\Models\User;
use App\Domain\People\Enums\OffboardingStatus;
use App\Domain\People\Models\Offboarding;
use App\Domain\People\Support\SalaryOnRecord;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * D-100: who is told about missing hours, and for which days it is still worth telling. Every role can log (D-09), so
 * there is no role filter: the audience is every active person who is not leaving.
 */
final class MissingHoursAudience
{
    /**
     * People with a working login and a real identity: not deactivated and not anonymised.
     *
     * @return Builder<User>
     */
    public static function active(): Builder
    {
        return User::query()->whereNull('banned_at')->whereNull('anonymized_at');
    }

    /**
     * Active people whose hours are checked: nobody with an offboarding that is not cancelled, whatever its stage.
     *
     * @return Builder<User>
     */
    public static function tracked(): Builder
    {
        return self::active()->whereNotIn('id', Offboarding::query()
            ->where('status', '!=', OffboardingStatus::Cancelled)
            ->select('user_id'));
    }

    /**
     * Whether the person could have logged on that date, so a gap there is one they can still fix: they had started,
     * a salary was on record (D-92) and the month is not locked (D-13).
     */
    public static function couldLogOn(User $user, CarbonImmutable $date): bool
    {
        if ($user->start_date !== null && $user->start_date->toDateString() > $date->toDateString()) {
            return false;
        }

        return SalaryOnRecord::covers((int) $user->getKey(), $date) && ! TimesheetLocks::isLocked($date);
    }
}
