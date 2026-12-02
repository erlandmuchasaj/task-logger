<?php

declare(strict_types=1);

use App\Domain\Identity\Enums\RoleName;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Permissions;
use App\Domain\Work\Actions\CreateLog;
use App\Domain\Work\Models\Log;
use App\Mcp\Servers\TaskLoggerServer;
use App\Mcp\Tools\LoggedTodayTool;
use App\Mcp\Tools\MyLogsTool;

it('D-94 logged-today says yes with the total, and counts only the caller', function (): void {
    $this->travelTo('2026-03-10 12:00:00');
    $setup = loggingSetup();
    resolve(CreateLog::class)->handle($setup['employee'], logData(['taskId' => $setup['task']->id, 'minutes' => 95]));
    Log::factory()->create(['user_id' => User::factory()->create()->id, 'date' => '2026-03-10', 'duration_minutes' => 400]);

    TaskLoggerServer::actingAs($setup['employee'])->tool(LoggedTodayTool::class)
        ->assertOk()
        ->assertSee('Yes, 1:35 logged for today (2026-03-10)')
        ->assertDontSee('6:40');
})->group('D-94');

it('D-94 logged-today says no when nothing is logged', function (): void {
    $this->travelTo('2026-03-10 12:00:00');

    TaskLoggerServer::actingAs(userWithRole(RoleName::Employee))->tool(LoggedTodayTool::class)
        ->assertSee('No, nothing is logged for today');
})->group('D-94');

it('D-94 my-logs lists the day with its total and never shows a rate', function (): void {
    $setup = loggingSetup(rateMinor: 987_654);
    resolve(CreateLog::class)->handle($setup['employee'], logData(['taskId' => $setup['task']->id, 'minutes' => 90, 'description' => 'Fixed the login']));

    TaskLoggerServer::actingAs($setup['employee'])->tool(MyLogsTool::class, ['date' => '2026-03-10'])
        ->assertSee([$setup['task']->name, '1:30', 'Fixed the login', 'Total: 1:30'])
        ->assertDontSee(['9876', '987654', 'EUR', 'rate']);
})->group('D-94');

it("D-94 my-logs refuses an impossible date and hides another person's logs", function (): void {
    $other = loggingSetup();
    resolve(CreateLog::class)->handle($other['employee'], logData(['taskId' => $other['task']->id]));
    $employee = userWithRole(RoleName::Employee);

    TaskLoggerServer::actingAs($employee)->tool(MyLogsTool::class, ['date' => '2026-02-30'])
        ->assertHasErrors(['The date must be a real date']);
    TaskLoggerServer::actingAs($employee)->tool(MyLogsTool::class, ['date' => '2026-03-10'])
        ->assertSee('Nothing is logged for 2026-03-10')
        ->assertDontSee($other['task']->name);
})->group('D-94');

it('D-93 a user without mcp.use is refused by every tool', function (): void {
    $user = User::factory()->create()->givePermissionTo(Permissions::LOGS_VIEW_OWN); // may see own logs, but has no mcp.use

    TaskLoggerServer::actingAs($user)->tool(LoggedTodayTool::class)
        ->assertHasErrors(['You are not allowed to do this.']);
})->group('D-93');
