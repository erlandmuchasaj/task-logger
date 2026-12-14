<?php

declare(strict_types=1);

namespace App\Domain\Work\Support;

use App\Domain\Identity\Models\User;
use App\Domain\Leave\Enums\LeaveStatus;
use App\Domain\Leave\Models\LeaveRequest;
use App\Domain\Leave\Support\LeaveSpan;
use App\Domain\MasterData\Models\Country;
use App\Domain\MasterData\Support\BankHolidays;
use App\Domain\Work\Data\HoursGap;
use App\Domain\Work\Models\Log;
use Carbon\CarbonImmutable;

/**
 * D-100: the one place that answers "on which days did this person log less than expected". A day is expected when it
 * is in the country's working week and is not a bank holiday (D-62 included). It expects the person's daily working
 * time (D-99); a half day of approved or taken leave halves it and a full day of leave removes it. The reminders, and
 * later the month-close checklist, read this and never repeat the rule. It does not use `WorkingMinutes`: that is the
 * working time of a month at the Financials 8 hours (D-91), and a gap is a question about one day and one person.
 */
final class MissingHours
{
    /** How far back a previous working day is searched for; a longer run of holidays and weekends means no check. */
    private const int LOOKBACK_DAYS = 31;

    /**
     * The days from `$from` to `$to` (inclusive, "2026-06-01") with fewer minutes logged than expected, oldest first.
     *
     * @return list<HoursGap>
     */
    public static function between(User $user, string $from, string $to): array
    {
        $calendar = self::calendar($user, $from, $to);
        $logged = self::loggedMinutes($user, $from, $to);
        $leaveParts = self::leaveParts($user, $from, $to);
        $dailyMinutes = $user->expectedDailyMinutes();
        $gaps = [];

        for ($day = CarbonImmutable::parse($from); $day->toDateString() <= $to; $day = $day->addDay()) {
            $date = $day->toDateString();

            if (! self::isWorkingDay($calendar, $day)) {
                continue;
            }

            $expected = match (count($leaveParts[$date] ?? [])) {
                2 => 0,
                1 => intdiv($dailyMinutes, 2),
                default => $dailyMinutes,
            };

            if (($logged[$date] ?? 0) < $expected) {
                $gaps[] = new HoursGap($day, $expected, $logged[$date] ?? 0);
            }
        }

        return $gaps;
    }

    /** The latest day before `$today` that is a working day for the person, or null when there is none close enough. */
    public static function previousWorkingDay(User $user, CarbonImmutable $today): ?CarbonImmutable
    {
        $earliest = $today->subDays(self::LOOKBACK_DAYS);
        $calendar = self::calendar($user, $earliest->toDateString(), $today->toDateString());

        for ($day = $today->subDay(); $day->greaterThanOrEqualTo($earliest); $day = $day->subDay()) {
            if (self::isWorkingDay($calendar, $day)) {
                return $day;
            }
        }

        return null;
    }

    public static function worksOn(User $user, CarbonImmutable $date): bool
    {
        return self::isWorkingDay(self::calendar($user, $date->toDateString(), $date->toDateString()), $date);
    }

    /**
     * Without a country the person has the default working week and no bank holidays, as on the log calendar.
     *
     * @return array{workingDays: list<int>, holidays: array<string, true>}
     */
    private static function calendar(User $user, string $from, string $to): array
    {
        $country = $user->country_id !== null ? Country::query()->find($user->country_id) : null;

        if (! $country instanceof Country) {
            return ['workingDays' => Country::defaultWorkingDays(), 'holidays' => []];
        }

        return ['workingDays' => $country->working_days, 'holidays' => BankHolidays::dates($country, $from, $to)];
    }

    /** @param  array{workingDays: list<int>, holidays: array<string, true>}  $calendar */
    private static function isWorkingDay(array $calendar, CarbonImmutable $day): bool
    {
        return in_array($day->dayOfWeekIso, $calendar['workingDays'], true) && ! isset($calendar['holidays'][$day->toDateString()]);
    }

    /** @return array<string, int> date => minutes */
    private static function loggedMinutes(User $user, string $from, string $to): array
    {
        $minutes = [];

        $rows = Log::query()
            ->where('user_id', $user->getKey())
            ->whereBetween('date', [$from, $to])
            ->groupBy('date')
            ->selectRaw('date, SUM(duration_minutes) as total')
            ->toBase()
            ->get();

        foreach ($rows as $row) {
            $minutes[(string) $row->date] = (int) $row->total;
        }

        return $minutes;
    }

    /**
     * The half days covered by approved or taken leave, from the same slots that the overlap check uses.
     *
     * @return array<string, array<string, true>> date => the parts ("am", "pm") that are covered
     */
    private static function leaveParts(User $user, string $from, string $to): array
    {
        $requests = LeaveRequest::query()
            ->where('user_id', $user->getKey())
            ->whereIn('status', [LeaveStatus::Approved, LeaveStatus::Taken])
            ->whereDate('start_date', '<=', $to)
            ->whereDate('end_date', '>=', $from)
            ->get();

        $parts = [];

        foreach ($requests as $request) {
            $span = new LeaveSpan($request->start_date, $request->end_date, $request->start_day_part, $request->end_day_part);

            foreach ($span->slots() as $slot) {
                [$date, $part] = explode(':', $slot, 2);

                if ($date >= $from && $date <= $to) {
                    $parts[$date][$part] = true;
                }
            }
        }

        return $parts;
    }
}
