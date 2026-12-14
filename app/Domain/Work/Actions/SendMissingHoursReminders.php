<?php

declare(strict_types=1);

namespace App\Domain\Work\Actions;

use App\Domain\Identity\Models\User;
use App\Domain\Work\Enums\MissingHoursNoticeKind;
use App\Domain\Work\Notifications\MissingHoursReminder;
use App\Domain\Work\Support\MissingHours;
use App\Domain\Work\Support\MissingHoursAudience;
use App\Domain\Work\Support\MissingHoursNotices;
use App\Domain\Work\Support\WorkCalendar;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Throwable;

/**
 * D-100, the daily job that tells a person their previous working day has missing hours. The day is worked out in the
 * person's own calendar (BR-34), and the job only speaks on a day the person works themselves, so a Monday run reminds
 * about Friday and a weekend run says nothing. Each day is claimed once per person (MissingHoursNotices), so a second
 * run, or two at once, sends nothing twice. Only the previous working day is looked at: an older gap is not repeated.
 */
final class SendMissingHoursReminders
{
    /** @return array{reminded: int} */
    public function handle(): array
    {
        $counts = ['reminded' => 0];

        MissingHoursAudience::tracked()->chunkById(100, function (Collection $users) use (&$counts): void {
            foreach ($users as $user) {
                if ($this->remind($user)) {
                    $counts['reminded']++;
                }
            }
        });

        return $counts;
    }

    private function remind(User $user): bool
    {
        $today = WorkCalendar::today($user);

        if (! MissingHours::worksOn($user, $today)) {
            return false;
        }

        $day = MissingHours::previousWorkingDay($user, $today);

        if (! $day instanceof CarbonImmutable || ! MissingHoursAudience::couldLogOn($user, $day)) {
            return false;
        }

        $gap = MissingHours::between($user, $day->toDateString(), $day->toDateString())[0] ?? null;

        if ($gap === null || ! MissingHoursNotices::claim((int) $user->getKey(), MissingHoursNoticeKind::Day, $day)) {
            return false;
        }

        // One failing mailbox must not stop everybody after it, and must not use up that person's claim.
        try {
            $user->notify(new MissingHoursReminder($gap));
        } catch (Throwable $throwable) {
            MissingHoursNotices::release((int) $user->getKey(), MissingHoursNoticeKind::Day, $day);
            report($throwable);

            return false;
        }

        return true;
    }
}
