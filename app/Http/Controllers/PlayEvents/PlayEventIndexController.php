<?php

declare(strict_types=1);

namespace App\Http\Controllers\PlayEvents;

use App\DataTransferObjects\PlayEvents\PlayEventFilters;
use App\Http\Requests\PlayEvents\PlayEventIndexRequest;
use App\Http\Resources\PlayEventResource;
use App\Queries\PlayEvents\PlayEventIndexQuery;
use App\Queries\PlayEvents\PlayEventQueryConstraints;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

/**
 * Returns a paginated, filterable list of Play Events.
 *
 * @example
 * GET /api/play-events?filter[card]=VC-100877&include=member&fields[play_events]=card,points&sort=-played_at
 */
final class PlayEventIndexController
{
    /*
    |--------------------------------------------------------------------------
    | Constructor
    |--------------------------------------------------------------------------
    */

    /**
     * Create a new PlayEventIndexController.
     *
     * @param PlayEventIndexQuery $indexQuery composes filters, sort, fields, and includes
     */
    public function __construct(
        private readonly PlayEventIndexQuery $indexQuery,
    ) {}

    /*
    |--------------------------------------------------------------------------
    | Public
    |--------------------------------------------------------------------------
    */

    /**
     * Return a page of Play Events.
     *
     * @param  PlayEventIndexRequest $request the validated index request
     * @return JsonResponse          the standard API success envelope with pagination meta
     */
    public function __invoke(PlayEventIndexRequest $request): JsonResponse
    {
        /*
        |--------------------------------------------------------------------------
        | Params
        |--------------------------------------------------------------------------
        */

        $filters = new PlayEventFilters(
            card: $request->cardFilter(),
            club: $request->clubFilter(),
        );

        $sort = $request->indexSort(
            PlayEventQueryConstraints::DEFAULT_SORT_COLUMN,
            PlayEventQueryConstraints::DEFAULT_SORT_DIRECTION,
        );
        $page = $request->safe()->integer('page', 1);
        $perPage = $request->safe()->integer('per_page', PlayEventQueryConstraints::DEFAULT_PER_PAGE);

        /*
        |--------------------------------------------------------------------------
        | Query
        |--------------------------------------------------------------------------
        */

        $paginator = $this->indexQuery->paginate(
            filters: $filters,
            sort: $sort,
            playEventFields: $request->playEventFields(),
            memberFields: $request->memberFields(),
            includes: $request->includes(),
            page: $page,
            perPage: $perPage,
        );

        /*
        |--------------------------------------------------------------------------
        | Response
        |--------------------------------------------------------------------------
        */

        return ApiResponse::success(
            data: PlayEventResource::collection($paginator->items()),
            message: 'Play Events Retrieved Successfully',
            meta: ['pagination' => ApiResponse::paginationMeta($paginator)],
        );
    }
}
