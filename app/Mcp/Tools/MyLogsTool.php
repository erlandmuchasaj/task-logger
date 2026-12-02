<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Domain\Identity\Models\User;
use App\Domain\Identity\Permissions;
use App\Domain\Work\Models\Log;
use App\Domain\Work\Support\MyDayLogs;
use App\Domain\Work\Support\MyWorkSummary;
use App\Mcp\Concerns\ActsAsEmployee;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

/** D-94: the employee's own logs for one day. No rate, amount or cost is ever part of the answer. */
#[Name('my-logs')]
#[Description("The employee's own time logs for one day: the task or project, the time as H:MM and the description of each, plus the day total.")]
#[IsReadOnly]
final class MyLogsTool extends Tool
{
    use ActsAsEmployee;

    public function handle(Request $request): Response
    {
        return $this->asEmployee($request, Permissions::LOGS_VIEW_OWN, function (User $user) use ($request): Response {
            $date = $this->dateArgument($request, $user)->toDateString();
            $logs = MyDayLogs::logs($user, $date);

            if ($logs->isEmpty()) {
                return Response::text("Nothing is logged for {$date}.");
            }

            $lines = $logs->map(fn (Log $log): string => '- '.$this->target($log).': '.MyWorkSummary::format($log->duration_minutes)
                .($log->description === null ? '' : ' - '.$log->description));

            return Response::text("Logs for {$date}:\n".$lines->implode("\n")."\nTotal: ".MyWorkSummary::format((int) $logs->sum('duration_minutes')));
        });
    }

    /** @return array<string, mixed> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'date' => $schema->string()->description('The day as YYYY-MM-DD. Today when left out.'),
        ];
    }

    private function target(Log $log): string
    {
        $project = $log->project->name;

        return $log->task === null ? "{$project} (direct)" : "{$project} - {$log->task->name}";
    }
}
