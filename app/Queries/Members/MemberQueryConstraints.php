<?php

declare(strict_types=1);

namespace App\Queries\Members;

/**
 * Allow-lists for the Member index.
 */
final class MemberQueryConstraints
{
    /*
    |--------------------------------------------------------------------------
    | Constants
    |--------------------------------------------------------------------------
    */

    /**
     * The `members` table name, used to qualify columns.
     *
     * @var string
     */
    public const TABLE = 'members';

    /**
     * Columns callers may sort on via `?sort=`.
     *
     * `points_balance` is an aggregate, so it is not a sort column.
     *
     * @var list<string>
     */
    public const ALLOWED_SORTS = ['card', 'name', 'id'];

    /**
     * Sparse fieldset keys a caller may request via `fields[members]=`.
     *
     * `points_balance` is in this list and must not be passed to `select()`.
     * It is a `withSum` aggregate. A null sum becomes 0 when the key is present.
     *
     * @var list<string>
     */
    public const ALLOWED_FIELDS = ['id', 'card', 'name', 'points_balance', 'created_at'];

    /**
     * Real columns from `ALLOWED_FIELDS`.
     *
     * `points_balance` is excluded so `IndexFieldsQuery` never selects it.
     *
     * @var list<string>
     */
    public const SELECTABLE_FIELDS = ['id', 'card', 'name', 'created_at'];

    /**
     * `fields[…]` keys the index accepts.
     *
     * The Member index has no include, so the only key is the root resource.
     *
     * @var list<string>
     */
    public const ALLOWED_FIELDS_KEYS = ['members'];

    /**
     * Relation keys callers may request via `?include=`.
     *
     * Empty on purpose: an unknown include is a 422, and this index has no relation.
     *
     * @var list<string>
     */
    public const ALLOWED_INCLUDES = [];

    /**
     * Sort column applied when `sort` is omitted.
     *
     * @var string
     */
    public const DEFAULT_SORT_COLUMN = 'card';

    /**
     * Sort direction applied when `sort` is omitted.
     *
     * @var string
     */
    public const DEFAULT_SORT_DIRECTION = 'asc';

    /**
     * Page size applied when `per_page` is omitted.
     *
     * @var int
     */
    public const DEFAULT_PER_PAGE = 25;

    /**
     * Hard maximum for `per_page`.
     *
     * @var int
     */
    public const MAX_PER_PAGE = 100;

    /**
     * The aggregate attribute name added by `withSum`.
     *
     * @var string
     */
    public const BALANCE_ATTRIBUTE = 'points_balance';

    /*
    |--------------------------------------------------------------------------
    | Public
    |--------------------------------------------------------------------------
    */

    /**
     * Columns to pass to `select()` for a Member fieldset.
     *
     * Null means every real column. `points_balance` is stripped because it is
     * not a column. A fieldset that names only the aggregate still selects `id`,
     * otherwise the query would have an empty column list.
     *
     * @param  list<string>|null $requested the validated `fields[members]` list, or null
     * @return list<string>|null the columns for `IndexFieldsQuery`, or null for the full column list
     */
    public static function selectableColumns(?array $requested): ?array
    {
        if ($requested === null) {
            return null;
        }

        $columns = array_values(array_intersect($requested, self::SELECTABLE_FIELDS));

        return $columns === [] ? ['id'] : $columns;
    }

    /**
     * Whether this fieldset should add the points sum.
     *
     * Omitted `fields[members]` is the full list, which includes the balance.
     * A fieldset that does not name `points_balance` must not select the aggregate,
     * or `whenAttributeSelected` would emit a key the caller did not ask for.
     *
     * @param  list<string>|null $requested the validated `fields[members]` list, or null
     * @return bool              true when the sum should be attached
     */
    public static function wantsBalance(?array $requested): bool
    {
        return $requested === null || in_array(self::BALANCE_ATTRIBUTE, $requested, true);
    }
}
