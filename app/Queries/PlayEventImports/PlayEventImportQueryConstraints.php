<?php

declare(strict_types=1);

namespace App\Queries\PlayEventImports;

/**
 * Allow-lists for the Play Event import index.
 */
final class PlayEventImportQueryConstraints
{
    /*
    |--------------------------------------------------------------------------
    | Constants
    |--------------------------------------------------------------------------
    */

    /**
     * The `play_event_imports` table name, used to qualify columns.
     *
     * @var string
     */
    public const TABLE = 'play_event_imports';

    /**
     * Columns callers may sort on via `?sort=`.
     *
     * Newest attempt first is the default.
     *
     * @var list<string>
     */
    public const ALLOWED_SORTS = ['created_at', 'id'];

    /**
     * Sparse fieldset columns a caller may request via `fields[play_event_imports]=`.
     *
     * `user_id` is absent, the same kind of hidden key as `member_id` on a Play
     * Event. There is no file body and no filesystem path.
     *
     * @var list<string>
     */
    public const ALLOWED_FIELDS = [
        'id',
        'source',
        'original_filename',
        'outcome',
        'created_count',
        'skipped_duplicate_count',
        'skipped_invalid_count',
        'message',
        'created_at',
    ];

    /**
     * `fields[…]` keys the index accepts.
     *
     * `users` constrains the eager-loaded User when `include=user`.
     *
     * @var list<string>
     */
    public const ALLOWED_FIELDS_KEYS = ['play_event_imports', 'users'];

    /**
     * Columns a nested User may expose on this index.
     *
     * Email and phone are not in the list, so `include=user` cannot widen into
     * the profile payload.
     *
     * @var list<string>
     */
    public const USER_FIELDS = ['id', 'name'];

    /**
     * Relation keys callers may request via `?include=`.
     *
     * @var list<string>
     */
    public const ALLOWED_INCLUDES = ['user'];

    /**
     * Sort column applied when `sort` is omitted.
     *
     * @var string
     */
    public const DEFAULT_SORT_COLUMN = 'created_at';

    /**
     * Sort direction applied when `sort` is omitted.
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
     * `user_id` is the belongs-to key for `include=user`. It is not an API field.
     *
     * @param  list<string> $includes the validated include keys
     * @return list<string> columns required on `play_event_imports`
     */
    public static function requiredSelectColumns(array $includes): array
    {
        if (! in_array('user', $includes, true)) {
            return [];
        }

        return ['user_id'];
    }
}
