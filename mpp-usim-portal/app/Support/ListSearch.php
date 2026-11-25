<?php

namespace App\Support;

use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;

/**
 * Search bar on every list of records (decision 34, 26 Nov 2026).
 *
 * The search runs in the database query, before pagination, on the query that already holds the
 * list's own access rule (own records, role, status tab), so it can only narrow what the user may
 * see. Matching is case-insensitive and literal: % and _ typed by the user are not wildcards.
 */
final class ListSearch
{
    public const PARAM = 'q';

    public const MAX = 100;

    /** Trimmed search text from ?q= ('' when there is none). Longer than MAX is a validation error. */
    public static function term(Request $request): string
    {
        $value = $request->validate([self::PARAM => ['nullable', 'string', 'max:'.self::MAX]])[self::PARAM] ?? '';

        return trim((string) preg_replace('/\s+/u', ' ', (string) $value));
    }

    /** "%text%" with LIKE wildcards escaped, lower-cased to pair with LOWER(column). */
    public static function like(string $term): string
    {
        return '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], mb_strtolower($term)).'%';
    }

    /**
     * Adds one grouped condition: the term appears in any of $columns. Each entry is
     *  - a column of the list's own table ('title'),
     *  - '@name' for a person's full name (first and last name together),
     *  - 'relation.column' or 'relation.@name' for a related record (whereHas),
     *  - a Closure(Builder $or, string $like, string $term) adding its own orWhere... conditions.
     */
    public static function apply(Builder|Relation $query, string $term, array $columns): Builder|Relation
    {
        if ($term === '') {
            return $query;
        }
        $like = self::like($term);

        return $query->where(function (Builder $w) use ($columns, $like, $term) {
            foreach ($columns as $column) {
                if ($column instanceof Closure) {
                    $column($w, $like, $term);
                } elseif (str_contains($column, '.')) {
                    [$relation, $related] = explode('.', $column, 2);
                    // AND inside the related query: an OR there would join the relation's own key condition.
                    $w->orWhereHas($relation, fn (Builder $r) => self::orLike($r, $related, $like, 'and'));
                } else {
                    self::orLike($w, $column, $like);
                }
            }
            // Only label conditions and none matched: the search matches nothing (an empty group would match everything).
            if ($w->getQuery()->wheres === []) {
                $w->whereRaw('1 = 0');
            }
        });
    }

    /**
     * Paginate after the search, keeping ?q= and the filters in every page link. A page number past the
     * end (the list shrank, or an old link) shows the last page instead of an empty list.
     */
    public static function paginate(Builder|Relation $query, int $perPage): LengthAwarePaginator
    {
        $page = (clone $query)->paginate($perPage)->withQueryString();

        if ($page->isEmpty() && $page->total() > 0 && $page->currentPage() > $page->lastPage()) {
            $page = $query->paginate($perPage, ['*'], 'page', $page->lastPage())->withQueryString();
        }

        return $page;
    }

    /** Condition for a column the page shows as words: matches the stored values whose label contains the term. */
    public static function labelled(string $column, array $labels): Closure
    {
        return function (Builder $or, string $like, string $term) use ($column, $labels) {
            $keys = self::matchingKeys($term, $labels);
            if ($keys) {
                $or->orWhereIn($or->qualifyColumn($column), $keys);
            }
        };
    }

    /** Condition for a record's reference number ("12" or "#12"). */
    public static function reference(string $column): Closure
    {
        return function (Builder $or, string $like, string $term) use ($column) {
            if (preg_match('/^#?(\d{1,18})$/', $term, $m)) {
                $or->orWhere($or->qualifyColumn($column), (int) $m[1]);
            }
        };
    }

    /** Keys of $labels whose visible label contains the term, for values the page shows as words (status, template, action). */
    public static function matchingKeys(string $term, array $labels): array
    {
        $needle = mb_strtolower($term);

        return array_keys(array_filter($labels, fn ($label) => str_contains(mb_strtolower((string) $label), $needle)));
    }

    private static function orLike(Builder $query, string $column, string $like, string $boolean = 'or'): void
    {
        $grammar = $query->getQuery()->getGrammar();

        $expression = $column === '@name'
            ? "CONCAT_WS(' ', ".$grammar->wrap($query->qualifyColumn('first_name')).', '.$grammar->wrap($query->qualifyColumn('last_name')).')'
            : $grammar->wrap($query->qualifyColumn($column));

        $query->whereRaw("LOWER({$expression}) LIKE ?", [$like], $boolean);
    }
}
