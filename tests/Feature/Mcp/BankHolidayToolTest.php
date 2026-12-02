<?php

declare(strict_types=1);

use App\Domain\Identity\Enums\RoleName;
use App\Domain\MasterData\Models\BankHoliday;
use App\Mcp\Servers\TaskLoggerServer;
use App\Mcp\Tools\BankHolidayTool;

it('D-94 bank-holiday names the holiday and never calls it a working day', function (): void {
    $employee = leaveSetup()['employee'];
    BankHoliday::factory()->create(['country_id' => $employee->country_id, 'name' => 'Labour Day', 'start_date' => '2026-06-01', 'end_date' => '2026-06-01']);

    TaskLoggerServer::actingAs($employee)->tool(BankHolidayTool::class, ['date' => '2026-06-01']) // a Monday
        ->assertSee(['Labour Day', 'It is not a working day'])
        ->assertDontSee('It is a working day');
})->group('D-94');

it('D-94 bank-holiday says an ordinary weekday is a working day, and a Sunday is not', function (): void {
    $employee = leaveSetup()['employee'];

    TaskLoggerServer::actingAs($employee)->tool(BankHolidayTool::class, ['date' => '2026-06-02'])
        ->assertSee(['not a bank holiday', 'It is a working day']);
    TaskLoggerServer::actingAs($employee)->tool(BankHolidayTool::class, ['date' => '2026-06-07'])
        ->assertSee('It is not a working day');
})->group('D-94');

it('D-94 bank-holiday points to HR when the person has no country', function (): void {
    $employee = userWithRole(RoleName::Employee);
    $employee->forceFill(['country_id' => null])->save();

    TaskLoggerServer::actingAs($employee->refresh())->tool(BankHolidayTool::class)
        ->assertSee('Ask HR');
})->group('D-94');
