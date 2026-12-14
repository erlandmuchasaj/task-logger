<?php

declare(strict_types=1);

namespace App\Domain\People\Support;

use App\Domain\Identity\Models\User;

/** D-99: the daily working times a part-time employee can be given, from config, and how they read ("4:00"). */
final class DailyWorkingTime
{
    /**
     * @param  int|null  $current  the value on record, kept as a choice even when the config list no longer has it
     * @return array<int, string> minutes => h:mm
     */
    public static function options(?int $current = null): array
    {
        $options = [];

        foreach ((array) config('task-logger.working_time.part_time_daily_minutes') as $minutes) {
            $options[(int) $minutes] = self::label((int) $minutes);
        }

        if ($current !== null) {
            $options[$current] ??= self::label($current);
        }

        ksort($options);

        return $options;
    }

    /** What a screen shows for a part-time person: the value, or the default when none is on record. */
    public static function describe(User $user): string
    {
        $label = self::label($user->expectedDailyMinutes());

        return $user->daily_working_minutes === null ? 'Not set ('.$label.' default)' : $label;
    }

    public static function label(int $minutes): string
    {
        return intdiv($minutes, 60).':'.mb_str_pad((string) ($minutes % 60), 2, '0', STR_PAD_LEFT);
    }
}
