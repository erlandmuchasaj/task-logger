<?php

declare(strict_types=1);

namespace App\Mcp\Servers;

use App\Mcp\Tools\BankHolidayTool;
use App\Mcp\Tools\LeaveBalanceTool;
use App\Mcp\Tools\LoggedTodayTool;
use App\Mcp\Tools\LogHoursTool;
use App\Mcp\Tools\MyLogsTool;
use App\Mcp\Tools\MyManagerTool;
use App\Mcp\Tools\MyOpenTasksTool;
use App\Mcp\Tools\RequestLeaveTool;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;

/** D-93, D-94: an employee's own agent reads and writes that employee's own data, as the owner of the access token. */
#[Name('Task Logger')]
#[Version('1.0.0')]
#[Instructions("Answers questions about the signed-in employee and logs their time or requests annual leave for them. Every tool acts as the owner of the access token and only ever touches their own data. Dates are YYYY-MM-DD and default to today in the employee's country. Time is shown as H:MM and leave in days.")]
final class TaskLoggerServer extends Server
{
    protected array $tools = [
        LoggedTodayTool::class,
        MyLogsTool::class,
        LeaveBalanceTool::class,
        MyManagerTool::class,
        BankHolidayTool::class,
        MyOpenTasksTool::class,
        LogHoursTool::class,
        RequestLeaveTool::class,
    ];
}
