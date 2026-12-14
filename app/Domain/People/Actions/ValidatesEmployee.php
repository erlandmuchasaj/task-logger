<?php

declare(strict_types=1);

namespace App\Domain\People\Actions;

use App\Domain\Identity\Enums\EmploymentType;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Support\PermissionCatalog;
use App\Domain\People\Data\EmployeeData;
use App\Domain\People\Support\ManagerChain;
use Illuminate\Validation\ValidationException;

trait ValidatesEmployee
{
    private function validateEmployee(EmployeeData $data, ?User $existing, bool $creating): void
    {
        $errors = [];

        $emailTaken = User::query()->withTrashed()->where('email', $data->email)
            ->when($existing, fn ($q) => $q->whereKeyNot($existing->getKey()))->exists();

        if (! filter_var($data->email, FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Enter a valid email address.';
        } elseif ($emailTaken) {
            $errors['email'] = 'This email is already in use.';
        }

        if ($creating) {
            foreach (['countryId' => 'country', 'departmentId' => 'department', 'employmentType' => 'employment_type', 'startDate' => 'start_date', 'position' => 'position'] as $property => $field) {
                if (blank($data->{$property})) {
                    $errors[$field] = 'This field is required.';
                }
            }
        }

        $dailyWorkingError = $this->dailyWorkingError($data, $existing);

        if ($dailyWorkingError !== null) {
            $errors['daily_working_minutes'] = $dailyWorkingError;
        }

        if ($data->managerId === null && ! PermissionCatalog::roleHoldsRoot($data->role)) {
            $errors['manager_id'] = 'Choose a manager. Only a superadmin has none.';
        }

        if (ManagerChain::wouldCycle($existing?->getKey(), $data->managerId)) {
            $errors['manager_id'] = 'A person cannot manage themselves or their own manager.';
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /** D-99: a part-time person keeps the value on record (none, or one since dropped from the list) until it is changed. */
    private function dailyWorkingError(EmployeeData $data, ?User $existing): ?string
    {
        if ($data->employmentType !== EmploymentType::PartTime) {
            return null;
        }

        if ($existing?->employment_type === EmploymentType::PartTime && $data->dailyWorkingMinutes === $existing->daily_working_minutes) {
            return null;
        }

        if ($data->dailyWorkingMinutes === null) {
            return 'Choose the daily working time of a part-time employee.';
        }

        if (! in_array($data->dailyWorkingMinutes, (array) config('task-logger.working_time.part_time_daily_minutes'), true)) {
            return 'Choose one of the listed daily working times.';
        }

        return null;
    }

    /** D-99: the value that is stored. Only a part-time person has one, so any other type clears it. */
    private function storedDailyWorkingMinutes(EmployeeData $data): ?int
    {
        return $data->employmentType === EmploymentType::PartTime ? $data->dailyWorkingMinutes : null;
    }
}
