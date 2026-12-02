<?php

declare(strict_types=1);

use App\Domain\Identity\Enums\RoleName;
use App\Domain\Leave\Actions\RequestLeave;
use App\Domain\Leave\Enums\LeaveStatus;
use App\Domain\Leave\Models\LeaveRequest;
use App\Mcp\Servers\TaskLoggerServer;
use App\Mcp\Tools\LeaveBalanceTool;
use App\Mcp\Tools\MyManagerTool;
use App\Mcp\Tools\RequestLeaveTool;

it('D-94 leave-balance mirrors the dashboard and adds the pending days', function (): void {
    $this->travelTo('2026-03-10 12:00:00');
    $manager = userWithRole(RoleName::Admin);
    $setup = leaveSetup(manager: $manager);
    grantDays($setup['employee'], $setup['annual'], '20.0');
    resolve(RequestLeave::class)->handle($setup['employee'], leaveData($setup['annual'], '2026-06-01', '2026-06-02'));

    TaskLoggerServer::actingAs($setup['employee'])->tool(LeaveBalanceTool::class)
        ->assertSee(['Left: 18.0', 'Taken this year: 0.0', 'Pending approval: 2.0']);
})->group('D-94');

it('D-94 leave-balance shows annual leave only, not sick leave', function (): void {
    $setup = leaveSetup();
    grantDays($setup['employee'], $setup['sick'], '9.0');

    TaskLoggerServer::actingAs($setup['employee'])->tool(LeaveBalanceTool::class)
        ->assertSee('Left: 0.0')
        ->assertDontSee('9.0');
})->group('D-94');

it('D-94 my-manager names the manager only, and says so when there is none', function (): void {
    $manager = userWithRole(RoleName::Admin);
    $withManager = leaveSetup(manager: $manager)['employee'];
    $without = leaveSetup()['employee'];

    TaskLoggerServer::actingAs($withManager)->tool(MyManagerTool::class)
        ->assertSee("{$manager->name} {$manager->surname}")
        ->assertDontSee($manager->email);
    TaskLoggerServer::actingAs($without)->tool(MyManagerTool::class)
        ->assertSee('No manager on record.');
})->group('D-94');

it('D-94 my-manager does not name a deactivated manager', function (): void {
    $manager = userWithRole(RoleName::Admin);
    $manager->forceFill(['banned_at' => now()])->save();
    $employee = leaveSetup(manager: $manager)['employee'];

    TaskLoggerServer::actingAs($employee)->tool(MyManagerTool::class)
        ->assertSee('No manager on record.');
})->group('D-94');

it('D-94 request-leave asks for annual leave, full days, and stays pending', function (): void {
    $this->travelTo('2026-03-10 12:00:00');
    $manager = userWithRole(RoleName::Admin);
    $setup = leaveSetup(manager: $manager);
    grantDays($setup['employee'], $setup['annual'], '20.0');

    TaskLoggerServer::actingAs($setup['employee'])->tool(RequestLeaveTool::class, ['start_date' => '2026-06-01', 'end_date' => '2026-06-03', 'reason' => 'Trip'])
        ->assertSee('3.0 days')
        ->assertSee('Pending');

    $request = LeaveRequest::query()->where('user_id', $setup['employee']->id)->sole();

    expect($request->leave_type_id)->toBe($setup['annual']->id)
        ->and($request->status)->toBe(LeaveStatus::Pending)
        ->and($request->reason)->toBe('Trip');
})->group('D-94');

it('D-94 request-leave defaults to today and refuses a day with no working time', function (): void {
    $this->travelTo('2026-03-14 12:00:00'); // a Saturday
    $setup = leaveSetup(manager: userWithRole(RoleName::Admin));
    grantDays($setup['employee'], $setup['annual'], '20.0');

    TaskLoggerServer::actingAs($setup['employee'])->tool(RequestLeaveTool::class)
        ->assertHasErrors(['no working days']);

    expect(LeaveRequest::query()->count())->toBe(0);
})->group('D-94');

it('D-94 request-leave is refused when the balance is too small', function (): void {
    $setup = leaveSetup(manager: userWithRole(RoleName::Admin));

    TaskLoggerServer::actingAs($setup['employee'])->tool(RequestLeaveTool::class, ['start_date' => '2026-06-01', 'end_date' => '2026-06-05'])
        ->assertHasErrors();

    expect(LeaveRequest::query()->count())->toBe(0);
})->group('D-94');

it('D-94 request-leave treats an empty end date as a one-day request', function (): void {
    $setup = leaveSetup(manager: userWithRole(RoleName::Admin));
    grantDays($setup['employee'], $setup['annual'], '20.0');

    TaskLoggerServer::actingAs($setup['employee'])->tool(RequestLeaveTool::class, ['start_date' => '2026-06-02', 'end_date' => ''])
        ->assertSee('1.0 day');

    expect(LeaveRequest::query()->where('user_id', $setup['employee']->id)->sole()->end_date->toDateString())->toBe('2026-06-02');
})->group('D-94');
