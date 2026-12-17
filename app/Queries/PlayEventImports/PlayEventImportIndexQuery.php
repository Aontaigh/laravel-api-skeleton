<?php

declare(strict_types=1);

namespace App\Queries\PlayEventImports;

use App\DataTransferObjects\IndexSort;
use App\DataTransferObjects\PlayEventImports\PlayEventImportFilters;
use App\Models\PlayEventImport;
use App\Queries\IndexFieldsQuery;
use App\Queries\IndexSortQuery;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Pagination\LengthAwarePaginator;
use InvalidArgumentException;

/**
 * Builds the paginated Play Event import index.
 */
final class PlayEventImportIndexQuery
{
    /*
    |--------------------------------------------------------------------------
    | Constructor
    |--------------------------------------------------------------------------
    */

    /**
     * Create a new PlayEventImportIndexQuery.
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
     * Return one page of import rows.
     *
     * @param  PlayEventImportFilters                     $filters      exact source filter
     * @param  IndexSort                                  $sort         the validated sort
     * @param  list<string>|null                          $importFields `fields[play_event_imports]`, or null for the full list
     * @param  list<string>|null                          $userFields   `fields[users]`, or null for id and name
     * @param  list<string>                               $includes     validated include keys
     * @param  int                                        $page         the 1-based page
     * @param  int                                        $perPage      the page size
     * @return LengthAwarePaginator<int, PlayEventImport> the page
     */
    public function paginate(
        PlayEventImportFilters $filters,
        IndexSort $sort,
        ?array $importFields,
        ?array $userFields,
        array $includes,
        int $page,
        int $perPage,
    ): LengthAwarePaginator {
        /** @var Builder<PlayEventImport> $query */
        $query = PlayEventImport::query();

        if ($filters->source !== null) {
            $query->where(PlayEventImportQueryConstraints::TABLE.'.source', $filters->source);
        }

        $this->sortQuery->apply(
            query: $query,
            sort: $sort,
            allowedSorts: PlayEventImportQueryConstraints::ALLOWED_SORTS,
            table: PlayEventImportQueryConstraints::TABLE,
        );

        $this->fieldsQuery->apply(
            query: $query,
            requestedFields: $importFields,
            allowedFields: PlayEventImportQueryConstraints::ALLOWED_FIELDS,
            table: PlayEventImportQueryConstraints::TABLE,
            requiredColumns: PlayEventImportQueryConstraints::requiredSelectColumns($includes),
        );

        $this->applyIncludes($query, $includes, $userFields);

        return $query->paginate($perPage, ['*'], 'page', $page);
    }

    /*
    |--------------------------------------------------------------------------
    | Private
    |--------------------------------------------------------------------------
    */

    /**
     * Eager-load `user` only when it was requested.
     *
     * @param  Builder<PlayEventImport> $query      the import query
     * @param  list<string>             $includes   validated include keys
     * @param  list<string>|null        $userFields sparse User columns
     * @return void
     */
    private function applyIncludes(Builder $query, array $includes, ?array $userFields): void
    {
        $allowed = array_values(array_intersect($includes, PlayEventImportQueryConstraints::ALLOWED_INCLUDES));

        if ($allowed === []) {
            return;
        }

        $with = [];

        foreach ($allowed as $include) {
            $with += match ($include) {
                'user' => ['user' => $this->userConstraint($userFields)],
                default => throw new InvalidArgumentException("Unmapped Include: {$include}"),
            };
        }

        $query->with($with);
    }

    /**
     * Constrain the User eager load to id and name.
     *
     * Email is not in the allow-list, so a fieldset cannot ask for it here.
     *
     * @param list<string>|null $userFields sparse User columns
     * @return Closure(Relation<*, *, *>): void the constraint passed to `with()`
     */
    private function userConstraint(?array $userFields): Closure
    {
        $fieldsQuery = $this->fieldsQuery;

        return static function (Relation $relation) use ($userFields, $fieldsQuery): void {
            $requested = $userFields === null
                ? null
                : array_values(array_intersect($userFields, PlayEventImportQueryConstraints::USER_FIELDS));

            $fieldsQuery->apply(
                query: $relation->getQuery(),
                requestedFields: $requested === [] ? ['id'] : $requested,
                allowedFields: PlayEventImportQueryConstraints::USER_FIELDS,
                table: 'users',
                requiredColumns: ['id'],
            );
        };
    }
}
