<?php

declare(strict_types=1);

namespace App\Domain\Work\Actions;

use App\Domain\Identity\Models\User;
use App\Domain\Work\Enums\MissingHoursNoticeKind;
use App\Domain\Work\Notifications\DirectReportsMissingHours;
use App\Domain\Work\Support\MissingHours;
use App\Domain\Work\Support\MissingHoursAudience;
use App\Domain\Work\Support\MissingHoursNotices;
use App\Domain\Work\Support\WorkCalendar;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;

/**
 * D-100, the weekly job that gives each manager one message about the last full week (Monday to Sunday, in the
 * manager's calendar): their direct reports with days of missing hours (the relationship of ADR-0007, whatever the
 * manager's role). Nothing is sent when there is nothing to report. The week is claimed once per manager, so a second
 * run in the same week sends nothing twice. A week the job missed is not made up.
 */
final class SendMissingHoursSummaries
{
    /** @return array{summarised: int} */
    public function handle(): array
    {
        $counts = ['summarised' => 0];

        MissingHoursAudience::active()->whereHas('directReports')->chunkById(100, function (Collection $managers) use (&$counts): void {
            foreach ($managers as $manager) {
                if ($this->summarise($manager)) {
                    $counts['summarised']++;
                }
            }
        });

        return $counts;
    }

    private function summarise(User $manager): bool
    {
        $weekStart = WorkCalendar::today($manager)->startOfWeek(CarbonInterface::MONDAY)->subWeek();
        $rows = $this->rowsFor($manager, $weekStart);

        if ($rows === [] || ! MissingHoursNotices::claim((int) $manager->getKey(), MissingHoursNoticeKind::Week, $weekStart)) {
            return false;
        }

        $manager->notify(new DirectReportsMissingHours($weekStart, $rows));

        return true;
    }

    /** @return list<array{name: string, dates: list<CarbonImmutable>}> */
    private function rowsFor(User $manager, CarbonImmutable $weekStart): array
    {
        $rows = [];

        $reports = MissingHoursAudience::tracked()->where('manager_id', $manager->getKey())->orderBy('name')->orderBy('surname')->get();

        foreach ($reports as $report) {
            // A report in an earlier timezone may not have reached the end of the week yet.
            $lastDay = $weekStart->addDays(6)->min(WorkCalendar::today($report)->subDay());

            if ($lastDay->lessThan($weekStart)) {
                continue;
            }

            $dates = [];

            foreach (MissingHours::between($report, $weekStart->toDateString(), $lastDay->toDateString()) as $gap) {
                if (MissingHoursAudience::couldLogOn($report, $gap->date)) {
                    $dates[] = $gap->date;
                }
            }

            if ($dates !== []) {
                $rows[] = ['name' => $report->getFilamentName(), 'dates' => $dates];
            }
        }

        return $rows;
    }
}
