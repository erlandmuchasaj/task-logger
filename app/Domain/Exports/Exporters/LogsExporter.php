<?php

declare(strict_types=1);

namespace App\Domain\Exports\Exporters;

use App\Domain\Identity\Models\User;
use App\Domain\Identity\Permissions;
use App\Domain\Work\Enums\LogType;
use App\Domain\Work\Models\Log;
use App\Domain\Work\Support\LogSearch;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * The list of logs, for finance (W-08 step 1). Filters: date_from, date_to, project_id, task_id, user_id, log_type, search (the table's search box, D-98).
 * They come from the browser through the all-logs table (D-98), so a malformed value is dropped, not trusted.
 */
final class LogsExporter implements Exporter
{
    public function canExport(User $user): bool
    {
        return $user->can(Permissions::LOGS_BROWSE_ALL)
            || ($user->can(Permissions::LOGS_EXPORT) && $user->can(Permissions::LOGS_VIEW_ANY));
    }

    public function columns(User $user): array
    {
        $columns = [
            'date' => 'Date', 'employee' => 'Employee', 'client' => 'Client', 'project' => 'Project', 'task' => 'Task',
            'technology' => 'Technology', 'hours' => 'Hours', 'duration' => 'Duration (h:mm)', 'minutes' => 'Minutes',
            'type' => 'Type', 'description' => 'Description',
        ];

        if ($user->can(Permissions::CLIENTS_VIEW_RATES)) {
            $columns += ['rate' => 'Hourly rate', 'currency' => 'Currency', 'amount' => 'Amount'];
        }

        return $columns;
    }

    /** @return Builder<*> */
    public function query(User $user, array $filters): Builder
    {
        return Log::query()
            ->with(['user', 'project.customer', 'task', 'technology'])
            ->when($this->date($filters, 'date_from'), fn (Builder $q, CarbonImmutable $from): Builder => $q->whereDate('date', '>=', $from))
            ->when($this->date($filters, 'date_to'), fn (Builder $q, CarbonImmutable $to): Builder => $q->whereDate('date', '<=', $to))
            ->when($this->id($filters, 'project_id'), fn (Builder $q, int $id): Builder => $q->where('project_id', $id))
            ->when($this->id($filters, 'task_id'), fn (Builder $q, int $id): Builder => $q->where('task_id', $id))
            ->when($this->id($filters, 'user_id'), fn (Builder $q, int $id): Builder => $q->where('user_id', $id))
            // A search of "0" is a real search: `when()` would read the string as false and export every log.
            ->when($this->text($filters, 'search') !== null, fn (Builder $q): Builder => LogSearch::apply($q, $this->text($filters, 'search') ?? ''))
            ->when(LogType::tryFrom($this->text($filters, 'log_type') ?? ''), fn (Builder $q, LogType $type): Builder => $q->where('log_type', $type));
    }

    public function row(Model $record, User $user): array
    {
        /** @var Log $log */
        $log = $record;

        $row = [
            'date' => $log->date->toDateString(),
            'employee' => $log->user->getFilamentName(),
            'client' => $log->project->customer->displayName(),
            'project' => $log->project->name,
            'task' => $log->task?->name,
            'technology' => $log->technology->name,
            'hours' => number_format($log->duration_minutes / 60, 2, '.', ''),
            'duration' => $log->duration(),
            'minutes' => $log->duration_minutes,
            'type' => $log->log_type->value,
            'description' => $log->description,
        ];

        if ($user->can(Permissions::CLIENTS_VIEW_RATES)) {
            $row += ['rate' => $log->rate()->toMajorString(), 'currency' => $log->rate_currency, 'amount' => $log->amount()->toMajorString()];
        }

        return $row;
    }

    /** @param  array<string, mixed>  $filters */
    private function date(array $filters, string $key): ?CarbonImmutable
    {
        $value = $this->text($filters, $key);

        if ($value === null || ! CarbonImmutable::canBeCreatedFromFormat($value, '!Y-m-d')) {
            return null;
        }

        $date = CarbonImmutable::createFromFormat('!Y-m-d', $value);

        return $date instanceof CarbonImmutable && $date->format('Y-m-d') === $value ? $date : null;
    }

    /** @param  array<string, mixed>  $filters */
    private function id(array $filters, string $key): ?int
    {
        $value = $filters[$key] ?? null;

        // Digits only: is_numeric() would read "1e3" or " 5" as an id.
        $id = is_int($value) || (is_string($value) && ctype_digit($value)) ? (int) $value : 0;

        return $id > 0 ? $id : null;
    }

    /** @param  array<string, mixed>  $filters */
    private function text(array $filters, string $key): ?string
    {
        return is_string($filters[$key] ?? null) ? $filters[$key] : null;
    }
}
