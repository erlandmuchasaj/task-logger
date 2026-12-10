<?php

declare(strict_types=1);

namespace App\Domain\People\Policies;

use App\Domain\Identity\Models\User;
use App\Domain\Identity\Permissions;

/**
 * Permission-only (SPEC 4.1). The directory is a separate, field-limited surface (BR-26); this policy
 * guards the management screens and the private HR record. A user has no extra right over their own
 * HR record (D-14 default).
 */
final class UserPolicy
{
    /** Open the employee management list: anyone who may see or change HR data or accounts. */
    public function viewAny(User $user): bool
    {
        return $user->can(Permissions::EMPLOYEES_VIEW_HR_RECORD)
            || $user->can(Permissions::EMPLOYEES_CREATE)
            || $user->can(Permissions::EMPLOYEES_UPDATE);
    }

    public function view(User $user, User $employee): bool
    {
        return $this->viewHrRecord($user, $employee);
    }

    public function viewHrRecord(User $user, User $employee): bool
    {
        return $user->can(Permissions::EMPLOYEES_VIEW_HR_RECORD);
    }

    public function create(User $user): bool
    {
        return $user->can(Permissions::EMPLOYEES_CREATE);
    }

    /** Open the edit page: account, HR record or skills rights. */
    public function update(User $user, User $employee): bool
    {
        return $this->updateAccount($user, $employee) || $this->updateHrRecord($user, $employee);
    }

    public function updateAccount(User $user, User $employee): bool
    {
        return $user->can(Permissions::EMPLOYEES_UPDATE);
    }

    /** D-65: the HR record of a root user needs employees.edit_root_profile on top, so HR cannot change a superadmin's profile. */
    public function updateHrRecord(User $user, User $employee): bool
    {
        return $user->can(Permissions::EMPLOYEES_UPDATE_HR_RECORD) && $this->mayTouchProfileOf($user, $employee);
    }

    /** D-77: only the person themselves, and only with the profile.update_own permission. */
    public function updateOwnProfile(User $user, User $employee): bool
    {
        return $user->is($employee) && $user->can(Permissions::PROFILE_UPDATE_OWN);
    }

    /** D-65: skills follow the HR record, or the account right for those who hold it. */
    public function updateSkills(User $user, User $employee): bool
    {
        return $this->updateAccount($user, $employee) || $this->updateHrRecord($user, $employee);
    }

    public function viewSalaries(User $user, User $employee): bool
    {
        return $user->can(Permissions::SALARIES_VIEW);
    }

    public function manageSalaries(User $user, User $employee): bool
    {
        return $user->can(Permissions::SALARIES_MANAGE);
    }

    public function deactivate(User $user, User $employee): bool
    {
        return $user->can(Permissions::EMPLOYEES_DEACTIVATE);
    }

    /** [OPTIONAL] D-47: employees.impersonate (superadmin). Who can be impersonated is a data rule in StartImpersonation. */
    public function impersonate(User $user, User $employee): bool
    {
        return $user->can(Permissions::EMPLOYEES_IMPERSONATE);
    }

    /** D-96: who may be impersonated is the superadmin's call, so it needs the same permission as impersonating. */
    public function setImpersonationAccess(User $user, User $employee): bool
    {
        return $user->can(Permissions::EMPLOYEES_IMPERSONATE);
    }

    /** D-53: set a new temporary password and email it. Same right as resending the set-password link. */
    public function resetPassword(User $user, User $employee): bool
    {
        return $this->updateAccount($user, $employee);
    }

    public function resetTwoFactor(User $user, User $employee): bool
    {
        return $user->can(Permissions::TWO_FACTOR_MANAGE);
    }

    /** Users are never hard-deleted: business history survives (SPEC 5.0). Deactivate instead. */
    public function delete(User $user, User $employee): bool
    {
        return false;
    }

    public function restore(User $user, User $employee): bool
    {
        return false;
    }

    public function forceDelete(User $user, User $employee): bool
    {
        return false;
    }

    private function mayTouchProfileOf(User $actor, User $employee): bool
    {
        return ! $employee->holdsRootAccess() || $actor->hasPermissionTo(Permissions::EMPLOYEES_EDIT_ROOT_PROFILE);
    }
}
