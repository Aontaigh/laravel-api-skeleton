<?php

declare(strict_types=1);

namespace App\Queries\Members;

use App\DataTransferObjects\IndexSort;
use App\DataTransferObjects\Members\MemberFilters;
use App\Models\Member;
use App\Queries\IndexFieldsQuery;
use App\Queries\IndexSortQuery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Builds the paginated Member index, including the points balance.
 */
final class MemberIndexQuery
{
    /*
    |--------------------------------------------------------------------------
    | Constructor
    |--------------------------------------------------------------------------
    */

    /**
     * Create a new MemberIndexQuery.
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
     * Return one page of Members.
     *
     * The sum is attached only when the fieldset includes `points_balance` or
     * the caller omitted `fields[members]`. It is never passed to `select()`.
     *
     * @param  MemberFilters                     $filters      exact card filter
     * @param  IndexSort                         $sort         the validated sort
     * @param  list<string>|null                 $memberFields `fields[members]`, or null for the full list
     * @param  int                               $page         the 1-based page
     * @param  int                               $perPage      the page size
     * @return LengthAwarePaginator<int, Member> the page
     */
    public function paginate(
        MemberFilters $filters,
        IndexSort $sort,
        ?array $memberFields,
        int $page,
        int $perPage,
    ): LengthAwarePaginator {
        /** @var Builder<Member> $query */
        $query = Member::query();

        if ($filters->card !== null) {
            $query->where(MemberQueryConstraints::TABLE.'.card', $filters->card);
        }

        $this->sortQuery->apply(
            query: $query,
            sort: $sort,
            allowedSorts: MemberQueryConstraints::ALLOWED_SORTS,
            table: MemberQueryConstraints::TABLE,
        );

        $this->fieldsQuery->apply(
            query: $query,
            requestedFields: MemberQueryConstraints::selectableColumns($memberFields),
            allowedFields: MemberQueryConstraints::SELECTABLE_FIELDS,
            table: MemberQueryConstraints::TABLE,
            requiredColumns: [],
        );

        if (MemberQueryConstraints::wantsBalance($memberFields)) {
            $query->withSum('playEvents as points_balance', 'points');
        }

        return $query->paginate($perPage, ['*'], 'page', $page);
    }
}
