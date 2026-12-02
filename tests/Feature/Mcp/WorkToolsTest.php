<?php

declare(strict_types=1);

use App\Domain\Identity\Enums\RoleName;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Permissions;
use App\Domain\Shared\Priority;
use App\Domain\Work\Actions\LockMonth;
use App\Domain\Work\Enums\TaskStatus;
use App\Domain\Work\Models\Log;
use App\Domain\Work\Models\Task;
use App\Domain\Work\Support\MyWorkSummary;
use App\Mcp\Servers\TaskLoggerServer;
use App\Mcp\Tools\LogHoursTool;
use App\Mcp\Tools\MyOpenTasksTool;
use Illuminate\Support\Facades\Date;

it('D-94 my-open-tasks ranks pinned, then priority, then due date, and stops at five', function (): void {
    $setup = loggingSetup();
    $make = fn (string $name, array $attributes = []): Task => Task::factory()->create([
        'project_id' => $setup['project']->id, 'technology_id' => $setup['technology']->id, 'assignee_id' => $setup['employee']->id,
        'name' => $name, 'status' => TaskStatus::Todo, 'priority' => Priority::Low, 'due_date' => null, 'force_to_log' => false, ...$attributes,
    ]);
    $setup['task']->forceFill(['status' => TaskStatus::Cancelled])->save();
    $make('Pinned', ['force_to_log' => true]);
    $make('Critical late', ['priority' => Priority::Critical, 'due_date' => '2026-09-01']);
    $make('Critical soon', ['priority' => Priority::Critical, 'due_date' => '2026-04-01']);
    $make('Critical undated', ['priority' => Priority::Critical]);
    $make('High', ['priority' => Priority::High]);
    $make('Sixth, low');
    $make('Closed', ['status' => TaskStatus::Completed, 'priority' => Priority::Critical]);
    Task::factory()->create(['priority' => Priority::Critical, 'name' => 'Somebody else task', 'status' => TaskStatus::Todo]);

    expect(MyWorkSummary::topOpenTasks($setup['employee'], 5)->pluck('name')->all())
        ->toBe(['Pinned', 'Critical soon', 'Critical late', 'Critical undated', 'High']);

    TaskLoggerServer::actingAs($setup['employee'])->tool(MyOpenTasksTool::class)
        ->assertSee(['Pinned', 'Critical soon', 'Critical late', 'Critical undated', 'High'])
        ->assertDontSee(['Sixth, low', 'Closed', 'Somebody else task']);
})->group('D-94');

it('D-94 log-hours logs on a task by id and by name, with today as the default date', function (): void {
    $this->travelTo('2026-03-10 12:00:00');
    $setup = loggingSetup();

    TaskLoggerServer::actingAs($setup['employee'])->tool(LogHoursTool::class, ['task' => (string) $setup['task']->id, 'hours' => 1, 'minutes' => 30, 'description' => 'Pairing'])
        ->assertSee('Logged 1:30');
    TaskLoggerServer::actingAs($setup['employee'])->tool(LogHoursTool::class, ['task' => mb_strtoupper($setup['task']->name), 'hours' => 0, 'minutes' => 15])
        ->assertSee('Logged 0:15');

    expect(Log::query()->where('user_id', $setup['employee']->id)->whereDate('date', '2026-03-10')->sum('duration_minutes'))->toEqual(105);
})->group('D-94');

it('D-94 log-hours accepts whole hours sent as a float and minutes sent as null, and refuses a fraction', function (): void {
    $setup = loggingSetup();
    $arguments = ['task' => (string) $setup['task']->id, 'date' => '2026-03-10'];

    TaskLoggerServer::actingAs($setup['employee'])->tool(LogHoursTool::class, [...$arguments, 'hours' => 2.0, 'minutes' => null])
        ->assertSee('Logged 2:00');
    TaskLoggerServer::actingAs($setup['employee'])->tool(LogHoursTool::class, [...$arguments, 'hours' => 1.5])
        ->assertHasErrors(['The hours must be a whole number.']);

    expect(Log::query()->where('user_id', $setup['employee']->id)->sum('duration_minutes'))->toEqual(120);
})->group('D-94');

it('D-94 log-hours returns the candidates when several tasks match, and logs nothing', function (): void {
    $setup = loggingSetup();
    $setup['task']->forceFill(['name' => 'Fix login page'])->save();
    Task::factory()->create(['project_id' => $setup['project']->id, 'technology_id' => $setup['technology']->id, 'assignee_id' => $setup['employee']->id, 'name' => 'Fix login emails', 'status' => TaskStatus::Todo]);

    TaskLoggerServer::actingAs($setup['employee'])->tool(LogHoursTool::class, ['task' => 'login', 'hours' => 1])
        ->assertHasErrors(['Several tasks match', 'Fix login page', 'Fix login emails']);

    expect(Log::query()->count())->toBe(0);
})->group('D-94');

it("D-94 log-hours cannot reach a closed task or another person's task", function (): void {
    $setup = loggingSetup();
    $other = loggingSetup();
    $setup['task']->forceFill(['status' => TaskStatus::Completed])->save();

    TaskLoggerServer::actingAs($setup['employee'])->tool(LogHoursTool::class, ['task' => (string) $setup['task']->id, 'hours' => 1])
        ->assertHasErrors(['No open task']);
    TaskLoggerServer::actingAs($setup['employee'])->tool(LogHoursTool::class, ['task' => (string) $other['task']->id, 'hours' => 1])
        ->assertHasErrors(['No open task']);

    expect(Log::query()->count())->toBe(0);
})->group('D-94');

it('D-94 BR-07 log-hours is refused in a locked month, in words', function (): void {
    $setup = loggingSetup();
    resolve(LockMonth::class)->handle(userWithRole(RoleName::Superadmin), Date::parse('2026-03-10'));

    TaskLoggerServer::actingAs($setup['employee'])->tool(LogHoursTool::class, ['task' => (string) $setup['task']->id, 'hours' => 1, 'date' => '2026-03-10'])
        ->assertHasErrors(['This month is locked for logging.']);

    expect(Log::query()->count())->toBe(0);
})->group('D-94', 'BR-07');

it('D-94 log-hours refuses minutes above 59, zero time and a day over 24 hours', function (array $arguments, string $message): void {
    $setup = loggingSetup();

    TaskLoggerServer::actingAs($setup['employee'])->tool(LogHoursTool::class, ['task' => (string) $setup['task']->id, 'date' => '2026-03-10', ...$arguments])
        ->assertHasErrors([$message]);
})->group('D-94')->with([
    'minutes' => [['hours' => 1, 'minutes' => 75], 'Minutes must be between 0 and 59.'],
    'zero' => [['hours' => 0], 'Log at least one minute.'],
    'text' => [['hours' => 'two'], 'The hours must be a whole number.'],
]);

it('D-94 log-hours needs the logs permission as well as mcp.use', function (): void {
    $setup = loggingSetup();
    $nobody = User::factory()->create()->givePermissionTo(Permissions::MCP_USE);

    TaskLoggerServer::actingAs($nobody)->tool(LogHoursTool::class, ['task' => (string) $setup['task']->id, 'hours' => 1])
        ->assertHasErrors(['You are not allowed to do this.']);
})->group('D-94', 'D-93');

it('D-94 log-hours refuses a missing task and a description that is not text', function (): void {
    $setup = loggingSetup();

    TaskLoggerServer::actingAs($setup['employee'])->tool(LogHoursTool::class, ['hours' => 1])
        ->assertHasErrors(['Say which task']);
    TaskLoggerServer::actingAs($setup['employee'])->tool(LogHoursTool::class, ['task' => (string) $setup['task']->id, 'hours' => 1, 'description' => ['one', 'two']])
        ->assertHasErrors(['must be text']);

    expect(Log::query()->count())->toBe(0);
})->group('D-94');
