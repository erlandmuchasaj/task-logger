<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Domain\Identity\Models\User;
use App\Domain\Identity\Permissions;
use App\Domain\Work\Actions\CreateLog;
use App\Domain\Work\Data\LogData;
use App\Domain\Work\Enums\LogType;
use App\Domain\Work\Models\Task;
use App\Domain\Work\Support\LogChoices;
use App\Domain\Work\Support\MyWorkSummary;
use App\Domain\Work\Support\TimesheetLocks;
use App\Mcp\Concerns\ActsAsEmployee;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;

/**
 * D-94: logs normal hours on one of the employee's own open tasks, through CreateLog, so every rule of the screen
 * holds (the 24 hour day, the locked month, the salary check). The task comes from the choices the person has (BR-03).
 */
#[Name('log-hours')]
#[Description("Logs time on one of the employee's own open tasks. Give the task by id or by name, whole hours and minutes, and optionally a date (today when left out) and a description.")]
final class LogHoursTool extends Tool
{
    use ActsAsEmployee;

    public function handle(Request $request): Response
    {
        return $this->asEmployee($request, Permissions::LOGS_CREATE_OWN, function (User $user) use ($request): Response {
            $date = $this->dateArgument($request, $user);
            $minutes = LogData::minutesFrom($this->wholeNumber($request, 'hours'), $this->wholeNumber($request, 'minutes'));

            if ($minutes === 0) {
                throw ValidationException::withMessages(['hours' => 'Log at least one minute.']);
            }

            $needle = $this->textArgument($request, 'task', 200);

            if ($needle === null) {
                throw ValidationException::withMessages(['task' => 'Say which task, by id or by name.']);
            }

            $matches = $this->matchingTasks($user, $needle);

            if ($matches->count() > 1) {
                $candidates = $matches->map(fn (Task $task): string => "- #{$task->id} {$task->name} ({$task->project->name})")->implode("\n");

                return Response::error("Several tasks match. Ask which one is meant, then call again with its id:\n{$candidates}");
            }

            $task = $matches->first();

            if (! $task instanceof Task) {
                return Response::error('No open task assigned to you matches that. Use my-open-tasks to see the ids.');
            }

            try {
                $log = resolve(CreateLog::class)->handle($user, new LogData(
                    date: $date,
                    minutes: $minutes,
                    type: LogType::NormalHours,
                    description: $this->textArgument($request, 'description'),
                    taskId: $task->id,
                ));
            } catch (AuthorizationException $authorizationException) {
                // BR-07: the policy refuses a locked month with a plain error, which the agent should be told in words.
                return TimesheetLocks::isLocked($date) ? Response::error('This month is locked for logging.') : throw $authorizationException;
            }

            return Response::text('Logged '.MyWorkSummary::format($log->duration_minutes)." on {$task->name} ({$task->project->name}) for {$date->toDateString()}.");
        });
    }

    /** @return array<string, mixed> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'task' => $schema->string()->description('The task id (for example 12) or its name, among the open tasks assigned to the employee.')->required(),
            'hours' => $schema->integer()->description('Whole hours, 0 or more.')->required(),
            'minutes' => $schema->integer()->description('Minutes, 0 to 59. 0 when left out.'),
            'date' => $schema->string()->description('The day as YYYY-MM-DD. Today when left out.'),
            'description' => $schema->string()->description('What was done.'),
        ];
    }

    /** @return Collection<int, Task> */
    private function matchingTasks(User $user, string $needle): Collection
    {
        if ($needle === '') {
            return new Collection;
        }

        $tasks = Task::query()->with('project:id,name')->whereKey(array_keys(LogChoices::taskOptions($user)))->get();

        if (ctype_digit($needle)) {
            $byId = $tasks->firstWhere('id', (int) $needle);

            if ($byId instanceof Task) {
                return new Collection([$byId]);
            }
        }

        $needle = mb_strtolower($needle);
        $exact = $tasks->filter(fn (Task $task): bool => mb_strtolower($task->name) === $needle);

        if ($exact->isNotEmpty()) {
            return $exact->values();
        }

        return $tasks->filter(fn (Task $task): bool => str_contains(mb_strtolower($task->name), $needle))->values();
    }

    private function wholeNumber(Request $request, string $key): int
    {
        $value = $request->get($key);

        // Clients that serialise 2 as 2.0, or send null for an optional field, mean the same as 2 and 0.
        if ($value === null) {
            return 0;
        }

        if (is_string($value) && ctype_digit($value)) {
            return (int) $value;
        }

        if (is_float($value) && is_finite($value) && abs($value) < 1_000_000 && floor($value) === $value) {
            return (int) $value;
        }

        if (! is_int($value)) {
            throw ValidationException::withMessages([$key => "The {$key} must be a whole number."]);
        }

        return $value;
    }
}
