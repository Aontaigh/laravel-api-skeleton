<?php

declare(strict_types=1);

namespace App\Queries\PlayEvents;

/**
 * Allow-lists for the Play Event index and its nested Member include.
 */
final class PlayEventQueryConstraints
{
    /*
    |--------------------------------------------------------------------------
    | Constants
    |--------------------------------------------------------------------------
    */

    /**
     * The `play_events` table name, used to qualify columns.
     *
     * @var string
     */
    public const TABLE = 'play_events';

    /**
     * Columns callers may sort on via `?sort=`.
     *
     * Newest play first is the default. Balance is an aggregate on the Member,
     * so it is not a sort column here.
     *
     * @var list<string>
     */
    public const ALLOWED_SORTS = ['played_at', 'id'];

    /**
     * Sparse fieldset columns a caller may request via `fields[play_events]=`.
     *
     * `member_id` is deliberately absent. It is selected only when `include=member`
     * needs the foreign key, and the Resource never emits it.
     *
     * @var list<string>
     */
    public const ALLOWED_FIELDS = [
        'id',
        'card',
        'club',
        'machine',
        'bet_id',
        'played_at',
        'stake_eur',
        'points',
        'status',
        'user_id',
        'play_event_import_id',
        'created_at',
    ];

    /**
     * `fields[…]` keys the index accepts.
     *
     * `members` constrains the eager-loaded Member when `include=member`.
     *
     * @var list<string>
     */
    public const ALLOWED_FIELDS_KEYS = ['play_events', 'members'];

    /**
     * Relation keys callers may request via `?include=`.
     *
     * @var list<string>
     */
    public const ALLOWED_INCLUDES = ['member'];

    /**
     * Sort column applied when `sort` is omitted.
     *
     * @var string
     */
    public const DEFAULT_SORT_COLUMN = 'played_at';

    /**
     * Sort direction applied when `sort` is omitted.
     *
     * Descending pairs with `played_at` so the demo reads the newest play first.
     *
     * @var string
     */
    public const DEFAULT_SORT_DIRECTION = 'desc';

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

    /*
    |--------------------------------------------------------------------------
    | Public
    |--------------------------------------------------------------------------
    */

    /**
     * Columns that must be selected even when a fieldset omits them.
     *
     * `member_id` is the belongs-to key. It is not an API field. Without it,
     * `include=member` cannot match the Member, and a fieldset cannot be used
     * to ask for the foreign key by name.
     *
     * @param  list<string> $includes the validated include keys
     * @return list<string> columns required on `play_events`
     */
    public static function requiredSelectColumns(array $includes): array
    {
        if (! in_array('member', $includes, true)) {
            return [];
        }

        return ['member_id'];
    }
}
