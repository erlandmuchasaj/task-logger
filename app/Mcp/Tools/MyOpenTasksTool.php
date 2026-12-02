<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Domain\Identity\Models\User;
use App\Domain\Identity\Permissions;
use App\Domain\Work\Models\Task;
use App\Domain\Work\Support\MyWorkSummary;
use App\Mcp\Concerns\ActsAsEmployee;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

/** D-94: the five open tasks to look at first. The ids are what log-hours accepts. */
#[Name('my-open-tasks')]
#[Description('The top 5 tasks assigned to the employee that are not completed or cancelled: pinned first, then the highest priority, then the soonest due date. Each has an id, a name, its project, a status and a due date.')]
#[IsReadOnly]
final class MyOpenTasksTool extends Tool
{
    use ActsAsEmployee;

    private const int LIMIT = 5;

    public function handle(Request $request): Response
    {
        return $this->asEmployee($request, Permissions::TASKS_VIEW_OWN, function (User $user): Response {
            $tasks = MyWorkSummary::topOpenTasks($user, self::LIMIT);

            if ($tasks->isEmpty()) {
                return Response::text('You have no open tasks.');
            }

            return Response::text($tasks->map(fn (Task $task): string => sprintf(
                '- #%d %s (%s), %s, due %s%s',
                $task->id,
                $task->name,
                $task->project->name,
                $task->status->getLabel(),
                $task->due_date === null ? 'no date' : $task->due_date->toDateString(),
                $task->force_to_log ? ', pinned' : '',
            ))->implode("\n"));
        });
    }
}
