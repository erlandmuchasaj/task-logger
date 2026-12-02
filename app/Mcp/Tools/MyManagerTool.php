<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Domain\Identity\Models\User;
use App\Domain\Leave\Support\LeaveApprovers;
use App\Mcp\Concerns\ActsAsEmployee;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

/** D-94: the manager's name and nothing else (no email, no HR field). A deactivated or anonymised manager is not named. */
#[Name('my-manager')]
#[Description("The name of the employee's manager.")]
#[IsReadOnly]
final class MyManagerTool extends Tool
{
    use ActsAsEmployee;

    public function handle(Request $request): Response
    {
        return $this->asEmployee($request, null, function (User $user): Response {
            $manager = LeaveApprovers::managerOf($user);

            return Response::text($manager instanceof User ? "Your manager is {$manager->name} {$manager->surname}." : 'No manager on record.');
        });
    }
}
