<?php

declare(strict_types=1);

namespace App\Http\Controllers\Members;

use App\DataTransferObjects\Members\MemberFilters;
use App\Http\Requests\Members\MemberIndexRequest;
use App\Http\Resources\MemberResource;
use App\Queries\Members\MemberIndexQuery;
use App\Queries\Members\MemberQueryConstraints;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

/**
 * Returns a paginated list of Members and their points balances.
 *
 * @example
 * GET /api/members?fields[members]=card,points_balance&sort=card
 */
final class MemberIndexController
{
    /*
    |--------------------------------------------------------------------------
    | Constructor
    |--------------------------------------------------------------------------
    */

    /**
     * Create a new MemberIndexController.
     *
     * @param MemberIndexQuery $indexQuery composes filters, sort, fields, and the points sum
     */
    public function __construct(
        private readonly MemberIndexQuery $indexQuery,
    ) {}

    /*
    |--------------------------------------------------------------------------
    | Public
    |--------------------------------------------------------------------------
    */

    /**
     * Return a page of Members.
     *
     * @param  MemberIndexRequest $request the validated index request
     * @return JsonResponse       the standard API success envelope with pagination meta
     */
    public function __invoke(MemberIndexRequest $request): JsonResponse
    {
        /*
        |--------------------------------------------------------------------------
        | Params
        |--------------------------------------------------------------------------
        */

        $filters = new MemberFilters(
            card: $request->cardFilter(),
        );

        $sort = $request->indexSort(
            MemberQueryConstraints::DEFAULT_SORT_COLUMN,
            MemberQueryConstraints::DEFAULT_SORT_DIRECTION,
        );
        $page = $request->safe()->integer('page', 1);
        $perPage = $request->safe()->integer('per_page', MemberQueryConstraints::DEFAULT_PER_PAGE);

        /*
        |--------------------------------------------------------------------------
        | Query
        |--------------------------------------------------------------------------
        */

        $paginator = $this->indexQuery->paginate(
            filters: $filters,
            sort: $sort,
            memberFields: $request->memberFields(),
            page: $page,
            perPage: $perPage,
        );

        /*
        |--------------------------------------------------------------------------
        | Response
        |--------------------------------------------------------------------------
        */

        return ApiResponse::success(
            data: MemberResource::collection($paginator->items()),
            message: 'Members Retrieved Successfully',
            meta: ['pagination' => ApiResponse::paginationMeta($paginator)],
        );
    }
}
