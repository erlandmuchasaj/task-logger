<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Domain\Identity\Models\User;
use App\Domain\Identity\Permissions;
use App\Domain\Leave\Actions\RequestLeave;
use App\Domain\Leave\Data\LeaveRequestData;
use App\Domain\Leave\Enums\DayPart;
use App\Domain\Leave\Support\Days;
use App\Domain\Leave\Support\LeaveOverview;
use App\Mcp\Concerns\ActsAsEmployee;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;

/**
 * D-94: requests annual leave through RequestLeave, for full days only, so the balance, overlap and working-day rules
 * of the screen hold. The request waits for a decision like any other (D-70).
 */
#[Name('request-leave')]
#[Description('Requests annual leave for full days. Give a start date and an end date (both default to today) and optionally a reason. The request goes to the manager for a decision.')]
final class RequestLeaveTool extends Tool
{
    use ActsAsEmployee;

    public function handle(Request $request): Response
    {
        return $this->asEmployee($request, Permissions::LEAVE_REQUESTS_CREATE_OWN, function (User $user) use ($request): Response {
            $typeId = LeaveOverview::typeId();

            if ($typeId === null) {
                throw ValidationException::withMessages(['leave_type' => 'Annual leave is not set up, so it cannot be requested.']);
            }

            $start = $this->dateArgument($request, $user, 'start_date');
            $end = in_array($request->get('end_date'), [null, ''], true) ? $start : $this->dateArgument($request, $user, 'end_date');

            $leave = resolve(RequestLeave::class)->handle($user, new LeaveRequestData(
                leaveTypeId: $typeId,
                startDate: $start,
                endDate: $end,
                startDayPart: DayPart::Full,
                endDayPart: DayPart::Full,
                reason: $this->textArgument($request, 'reason'),
            ));

            return Response::text(sprintf(
                'Annual leave requested from %s to %s, %s days. Status: %s.',
                $start->toDateString(),
                $end->toDateString(),
                Days::format(Days::tenths($leave->days_requested)),
                $leave->status->getLabel(),
            ));
        });
    }

    /** @return array<string, mixed> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'start_date' => $schema->string()->description('First day off as YYYY-MM-DD. Today when left out.'),
            'end_date' => $schema->string()->description('Last day off as YYYY-MM-DD. The start date when left out.'),
            'reason' => $schema->string()->description('An optional reason.'),
        ];
    }
}
