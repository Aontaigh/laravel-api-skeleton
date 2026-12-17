<?php

declare(strict_types=1);

namespace App\Queries\PlayEvents;

use App\DataTransferObjects\IndexSort;
use App\DataTransferObjects\PlayEvents\PlayEventFilters;
use App\Models\PlayEvent;
use App\Queries\IndexFieldsQuery;
use App\Queries\IndexSortQuery;
use App\Queries\Members\MemberQueryConstraints;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Pagination\LengthAwarePaginator;
use InvalidArgumentException;

/**
 * Builds the paginated Play Event index.
 */
final class PlayEventIndexQuery
{
    /*
    |--------------------------------------------------------------------------
    | Constructor
    |--------------------------------------------------------------------------
    */

    /**
     * Create a new PlayEventIndexQuery.
     *
     * @param IndexSortQuery   $sortQuery   composes validated sort onto the builder
     * @param IndexFieldsQuery $fieldsQuery composes sparse fieldsets onto the builder
     */
    public function __construct(
        private readonly IndexSortQuery $sortQuery,
        private readonly IndexFieldsQuery $fieldsQuery,
    ) {}

    /*
    |--------------------------------------------------------------------------
    | Public
    |--------------------------------------------------------------------------
    */

    /**
     * Return one page of Play Events.
     *
     * @param  PlayEventFilters                     $filters         exact card and club filters
     * @param  IndexSort                            $sort            the validated sort
     * @param  list<string>|null                    $playEventFields `fields[play_events]`, or null for the full list
     * @param  list<string>|null                    $memberFields    `fields[members]`, or null when the include uses every Member field
     * @param  list<string>                         $includes        validated include keys
     * @param  int                                  $page            the 1-based page
     * @param  int                                  $perPage         the page size
     * @return LengthAwarePaginator<int, PlayEvent> the page
     */
    public function paginate(
        PlayEventFilters $filters,
        IndexSort $sort,
        ?array $playEventFields,
        ?array $memberFields,
        array $includes,
        int $page,
        int $perPage,
    ): LengthAwarePaginator {
        /** @var Builder<PlayEvent> $query */
        $query = PlayEvent::query();

        if ($filters->card !== null) {
            $query->where(PlayEventQueryConstraints::TABLE.'.card', $filters->card);
        }

        if ($filters->club !== null) {
            $query->where(PlayEventQueryConstraints::TABLE.'.club', $filters->club);
        }

        $this->sortQuery->apply(
            query: $query,
            sort: $sort,
            allowedSorts: PlayEventQueryConstraints::ALLOWED_SORTS,
            table: PlayEventQueryConstraints::TABLE,
        );

        $this->fieldsQuery->apply(
            query: $query,
            requestedFields: $playEventFields,
            allowedFields: PlayEventQueryConstraints::ALLOWED_FIELDS,
            table: PlayEventQueryConstraints::TABLE,
            requiredColumns: PlayEventQueryConstraints::requiredSelectColumns($includes),
        );

        $this->applyIncludes($query, $includes, $memberFields);

        return $query->paginate($perPage, ['*'], 'page', $page);
    }

    /*
    |--------------------------------------------------------------------------
    | Private
    |--------------------------------------------------------------------------
    */

    /**
     * Eager-load `member` only when it was requested.
     *
     * @param  Builder<PlayEvent> $query        the Play Event query
     * @param  list<string>       $includes     validated include keys
     * @param  list<string>|null  $memberFields sparse Member columns
     * @return void
     */
    private function applyIncludes(Builder $query, array $includes, ?array $memberFields): void
    {
        $allowed = array_values(array_intersect($includes, PlayEventQueryConstraints::ALLOWED_INCLUDES));

        if ($allowed === []) {
            return;
        }

        $with = [];

        foreach ($allowed as $include) {
            $with += match ($include) {
                'member' => ['member' => $this->memberConstraint($memberFields)],
                default => throw new InvalidArgumentException("Unmapped Include: {$include}"),
            };
        }

        $query->with($with);
    }

    /**
     * Constrain the Member eager load to real columns, plus the balance when asked.
     *
     * `id` is always selected on the related row so the belongs-to match has a
     * key. `points_balance` is a sum, never a selected column.
     *
     * @param list<string>|null $memberFields sparse Member columns
     * @return Closure(Relation<*, *, *>): void the constraint passed to `with()`
     */
    private function memberConstraint(?array $memberFields): Closure
    {
        $fieldsQuery = $this->fieldsQuery;

        return static function (Relation $relation) use ($memberFields, $fieldsQuery): void {
            $fieldsQuery->apply(
                query: $relation->getQuery(),
                requestedFields: MemberQueryConstraints::selectableColumns($memberFields),
                allowedFields: MemberQueryConstraints::SELECTABLE_FIELDS,
                table: MemberQueryConstraints::TABLE,
                requiredColumns: ['id'],
            );

            if (MemberQueryConstraints::wantsBalance($memberFields)) {
                $relation->getQuery()->withSum('playEvents as points_balance', 'points');
            }
        };
    }
}
