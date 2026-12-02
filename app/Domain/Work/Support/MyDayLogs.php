<?php

declare(strict_types=1);

namespace App\Domain\Work\Support;

use App\Domain\Identity\Models\User;
use App\Domain\Work\Models\Log;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/** A person's own logs for one calendar date (BR-34): the day on My Day and the same day for an MCP agent (D-94). */
final class MyDayLogs
{
    /**
     * @return Builder<Log>
     */
    public static function query(User $user, string $date): Builder
    {
        return Log::query()->where('user_id', $user->getKey())->whereDate('date', $date);
    }

    /** @return Collection<int, Log> */
    public static function logs(User $user, string $date): Collection
    {
        return self::query($user, $date)->with(['project', 'task'])->orderBy('id')->get();
    }

    public static function totalMinutes(User $user, string $date): int
    {
        return (int) self::query($user, $date)->sum('duration_minutes');
    }
}
