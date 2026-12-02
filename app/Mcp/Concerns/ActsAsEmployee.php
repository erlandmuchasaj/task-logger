<?php

declare(strict_types=1);

namespace App\Mcp\Concerns;

use App\Domain\Identity\Models\User;
use App\Domain\Identity\Permissions;
use App\Domain\Work\Support\WorkCalendar;
use App\Filament\Support\CalendarInput;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;

/**
 * What every tool shares (D-94): it acts as the owner of the access token and never takes a user id, it checks
 * the permissions again on every call (a role can change after a token was made), and a broken rule comes back
 * as tool error text instead of an exception.
 */
trait ActsAsEmployee
{
    private const string NOT_ALLOWED = 'You are not allowed to do this.';

    /**
     * @param  Closure(User): Response  $callback
     */
    private function asEmployee(Request $request, ?string $permission, Closure $callback): Response
    {
        $user = $request->user();

        if (! $user instanceof User || ! $user->can(Permissions::MCP_USE) || ($permission !== null && ! $user->can($permission))) {
            return Response::error(self::NOT_ALLOWED);
        }

        try {
            return $callback($user);
        } catch (ValidationException $validationException) {
            return Response::error(implode(' ', Arr::flatten($validationException->errors())));
        } catch (AuthorizationException) {
            return Response::error(self::NOT_ALLOWED);
        }
    }

    /** The optional `date` argument, in the person's own calendar. Today when it is missing. */
    private function dateArgument(Request $request, User $user, string $key = 'date'): CarbonImmutable
    {
        $value = $request->get($key);

        if ($value === null || $value === '') {
            return WorkCalendar::today($user);
        }

        $date = is_string($value) ? CalendarInput::parseDate($value) : null;

        if (! $date instanceof CarbonImmutable) {
            throw ValidationException::withMessages([$key => "The {$key} must be a real date written as YYYY-MM-DD."]);
        }

        return $date;
    }

    /** A free-text argument, trimmed, or null when empty. */
    private function textArgument(Request $request, string $key, int $max = 1000): ?string
    {
        $value = $request->get($key);

        if ($value === null) {
            return null;
        }

        if (! is_scalar($value)) {
            throw ValidationException::withMessages([$key => "The {$key} must be text."]);
        }

        $value = mb_trim((string) $value);

        if (mb_strlen($value) > $max) {
            throw ValidationException::withMessages([$key => "The {$key} cannot be longer than {$max} characters."]);
        }

        return $value === '' ? null : $value;
    }
}
