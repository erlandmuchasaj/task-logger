<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Domain\Identity\Models\User;
use App\Domain\Identity\Permissions;
use App\Domain\Work\Support\MyDayLogs;
use App\Domain\Work\Support\MyWorkSummary;
use App\Domain\Work\Support\WorkCalendar;
use App\Mcp\Concerns\ActsAsEmployee;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

/** D-94: has the signed-in employee logged time today. */
#[Name('logged-today')]
#[Description("Whether the employee has logged any time today, with the total as H:MM. Today is the date in the employee's own country.")]
#[IsReadOnly]
final class LoggedTodayTool extends Tool
{
    use ActsAsEmployee;

    public function handle(Request $request): Response
    {
        return $this->asEmployee($request, Permissions::LOGS_VIEW_OWN, function (User $user): Response {
            $today = WorkCalendar::today($user)->toDateString();
            $minutes = MyDayLogs::totalMinutes($user, $today);

            if ($minutes === 0) {
                return Response::text("No, nothing is logged for today ({$today}).");
            }

            return Response::text('Yes, '.MyWorkSummary::format($minutes)." logged for today ({$today}).");
        });
    }
}
