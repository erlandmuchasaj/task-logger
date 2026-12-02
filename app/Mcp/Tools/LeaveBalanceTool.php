<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Domain\Identity\Models\User;
use App\Domain\Identity\Permissions;
use App\Domain\Leave\Support\Days;
use App\Domain\Leave\Support\LeaveOverview;
use App\Mcp\Concerns\ActsAsEmployee;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

/** D-94: the same annual-leave figures as the dashboard (D-78), plus the days still waiting for a decision. */
#[Name('leave-balance')]
#[Description("The employee's annual leave: days left, days taken this year and days pending approval. Other kinds of leave are not included.")]
#[IsReadOnly]
final class LeaveBalanceTool extends Tool
{
    use ActsAsEmployee;

    public function handle(Request $request): Response
    {
        return $this->asEmployee($request, Permissions::LEAVE_REQUESTS_VIEW_OWN, function (User $user): Response {
            $remaining = LeaveOverview::remaining($user);

            if ($remaining === null) {
                return Response::text('Annual leave is not set up, so there is no balance to show.');
            }

            return Response::text(implode("\n", [
                'Annual leave, in days:',
                '- Left: '.Days::format($remaining),
                '- Taken this year: '.Days::format(LeaveOverview::takenThisYear($user)),
                '- Pending approval: '.Days::format((int) LeaveOverview::pending($user)),
            ]));
        });
    }
}
