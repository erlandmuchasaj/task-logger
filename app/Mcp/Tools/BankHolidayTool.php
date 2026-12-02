<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Domain\Identity\Models\User;
use App\Domain\MasterData\Models\Country;
use App\Domain\MasterData\Support\BankHolidays;
use App\Domain\MasterData\Support\HolidayOccurrence;
use App\Mcp\Concerns\ActsAsEmployee;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

/** D-94: is a day a bank holiday in the employee's country, and is it a working day there. */
#[Name('bank-holiday')]
#[Description("Whether a day is a bank holiday in the employee's country, and whether it is a working day there.")]
#[IsReadOnly]
final class BankHolidayTool extends Tool
{
    use ActsAsEmployee;

    public function handle(Request $request): Response
    {
        return $this->asEmployee($request, null, function (User $user) use ($request): Response {
            $country = $user->country;

            if (! $country instanceof Country) {
                return Response::text('No country is set on your record, so there is no holiday calendar to check. Ask HR to set it.');
            }

            $date = $this->dateArgument($request, $user);
            $holiday = BankHolidays::on($country, $date->toDateString());
            $day = $date->toDateString();

            // A bank holiday is never a working day, whatever weekday it falls on, as on the log calendar.
            if ($holiday instanceof HolidayOccurrence) {
                return Response::text("{$day} is a bank holiday in {$country->name}: {$holiday->label()}. It is not a working day.");
            }

            $working = $country->isWorkingDay($date->dayOfWeekIso) ? 'a working day' : 'not a working day';

            return Response::text("{$day} is not a bank holiday in {$country->name}. It is {$working}.");
        });
    }

    /** @return array<string, mixed> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'date' => $schema->string()->description('The day as YYYY-MM-DD. Today when left out.'),
        ];
    }
}
