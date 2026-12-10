<?php

declare(strict_types=1);

namespace App\Domain\Identity\Actions;

use App\Domain\Identity\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Support\CauserResolver;

/** [OPTIONAL] D-96: the superadmin decides whether a person can be impersonated. Perm employees.impersonate. */
final class SetImpersonationAccess
{
    public function handle(User $actor, User $employee, bool $allowed): User
    {
        Gate::forUser($actor)->authorize('setImpersonationAccess', $employee);

        if ($employee->holdsRootAccess()) {
            throw ValidationException::withMessages(['employee' => 'A root user can never be impersonated, so there is nothing to switch.']);
        }

        return resolve(CauserResolver::class)->withCauser($actor, fn (): User => DB::transaction(function () use ($employee, $allowed): User {
            $employee->forceFill(['can_be_impersonated' => $allowed])->save();

            return $employee->refresh();
        }));
    }
}
