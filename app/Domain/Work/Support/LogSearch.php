<?php

declare(strict_types=1);

namespace App\Domain\Work\Support;

use Illuminate\Database\Eloquent\Builder;

/**
 * The search of the all-logs page (D-98), shared by its table and its export so the file holds the rows the
 * table showed. Every word must match the person's name or surname, the description, the task or the project.
 */
final class LogSearch
{
    private const int MAX_LENGTH = 1_000;

    private const int MAX_WORDS = 50;

    /**
     * @param  Builder<*>  $query
     * @return Builder<*>
     */
    public static function apply(Builder $query, string $search): Builder
    {
        foreach (self::words($search) as $word) {
            $like = '%'.addcslashes($word, '%_\\').'%';

            $query->where(fn (Builder $match): Builder => $match
                ->where('description', 'like', $like)
                ->orWhereHas('user', fn (Builder $user): Builder => $user->whereAny(['name', 'surname'], 'like', $like))
                ->orWhereHas('task', fn (Builder $task): Builder => $task->where('name', 'like', $like))
                ->orWhereHas('project', fn (Builder $project): Builder => $project->where('name', 'like', $like)));
        }

        return $query;
    }

    /** @return list<string> */
    private static function words(string $search): array
    {
        $search = mb_substr($search, 0, self::MAX_LENGTH);
        $words = preg_split('/\s+/u', $search, -1, PREG_SPLIT_NO_EMPTY);

        if ($words === false || $words === []) {
            return [];
        }

        // A search of many words is read as one phrase, so it cannot stack hundreds of joins.
        return count($words) > self::MAX_WORDS ? [mb_trim($search)] : $words;
    }
}
