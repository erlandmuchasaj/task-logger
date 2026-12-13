<?php

declare(strict_types=1);

namespace App\Domain\Work\Policies;

use App\Domain\Identity\Models\User;
use App\Domain\Identity\Permissions;
use App\Domain\Work\Models\Log;
use App\Domain\Work\Support\TimesheetLocks;
use Carbon\CarbonInterface;

/**
 * Permission-first (SPEC 4.1). Open months: people create, edit and delete only their own logs. A locked
 * month (D-13, BR-07): employees cannot touch it at all; people with logs.edit_locked (admin, superadmin)
 * can create their own and correct anyone's. [ASSUMED D-39] Beyond that, only logs.manage_all (the superadmin, D-98)
 * edits or deletes other people's logs, from the all-logs page.
 */
final class LogPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(Permissions::LOGS_VIEW_ANY) || $user->can(Permissions::LOGS_VIEW_OWN);
    }

    public function view(User $user, Log $log): bool
    {
        return $user->can(Permissions::LOGS_VIEW_ANY)
            || ($user->can(Permissions::LOGS_VIEW_OWN) && $log->user_id === $user->getKey());
    }

    /** The all-logs page (D-98): its own permission, so holding view_any (the assistant) does not open it. */
    public function browseAll(User $user): bool
    {
        return $user->can(Permissions::LOGS_BROWSE_ALL);
    }

    /**
     * Edit and delete on the all-logs page. Not the update and delete abilities: logs.edit_locked would let the admin in.
     * It only decides whether the buttons show: UpdateLog and DeleteLog still authorise `update` and `delete`, so a role
     * granted this permission without root access would also need those abilities (D-98 gives it to the superadmin alone).
     */
    public function manageAll(User $user): bool
    {
        return $user->can(Permissions::LOGS_MANAGE_ALL);
    }

    public function create(User $user): bool
    {
        return $user->can(Permissions::LOGS_CREATE_OWN);
    }

    /** May this user add a log of their own for that date? */
    public function createOn(User $user, CarbonInterface $date): bool
    {
        return $user->can(Permissions::LOGS_CREATE_OWN)
            && (! TimesheetLocks::isLocked($date) || $user->can(Permissions::LOGS_EDIT_LOCKED));
    }

    public function update(User $user, Log $log): bool
    {
        if (TimesheetLocks::isLocked($log->date)) {
            return $user->can(Permissions::LOGS_EDIT_LOCKED);
        }

        return $log->user_id === $user->getKey() && $user->can(Permissions::LOGS_UPDATE_OWN);
    }

    public function delete(User $user, Log $log): bool
    {
        if (TimesheetLocks::isLocked($log->date)) {
            return $user->can(Permissions::LOGS_EDIT_LOCKED);
        }

        return $log->user_id === $user->getKey() && $user->can(Permissions::LOGS_DELETE_OWN);
    }

    public function export(User $user): bool
    {
        return $user->can(Permissions::LOGS_EXPORT);
    }
}
