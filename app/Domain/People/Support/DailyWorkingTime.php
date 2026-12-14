<?php

declare(strict_types=1);

namespace App\Domain\People\Support;

/** D-99: the daily working times a part-time employee can be given, from config, and how they read ("4:00"). */
final class DailyWorkingTime
{
    /** @return array<int, string> minutes => h:mm */
    public static function options(): array
    {
        $options = [];

        foreach ((array) config('task-logger.working_time.part_time_daily_minutes') as $minutes) {
            $options[(int) $minutes] = self::label((int) $minutes);
        }

        return $options;
    }

    public static function label(int $minutes): string
    {
        return intdiv($minutes, 60).':'.mb_str_pad((string) ($minutes % 60), 2, '0', STR_PAD_LEFT);
    }
}
