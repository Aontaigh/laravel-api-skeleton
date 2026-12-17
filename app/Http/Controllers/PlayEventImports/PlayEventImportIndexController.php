<?php

declare(strict_types=1);

namespace App\Http\Controllers\PlayEventImports;

use App\DataTransferObjects\PlayEventImports\PlayEventImportFilters;
use App\Http\Requests\PlayEventImports\PlayEventImportIndexRequest;
use App\Http\Resources\PlayEventImportResource;
use App\Queries\PlayEventImports\PlayEventImportIndexQuery;
use App\Queries\PlayEventImports\PlayEventImportQueryConstraints;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

/**
 * Returns a paginated list of Play Event import audit rows.
 *
 * @example
 * GET /api/play-event-imports?filter[source]=upload&include=user&sort=-created_at
 */
final class PlayEventImportIndexController
{
    /*
    |--------------------------------------------------------------------------
    | Constructor
    |--------------------------------------------------------------------------
    */

    /**
     * Create a new PlayEventImportIndexController.
     *
     * @param PlayEventImportIndexQuery $indexQuery composes filters, sort, fields, and includes
     */
    public function __construct(
        private readonly PlayEventImportIndexQuery $indexQuery,
    ) {}

    /*
    |--------------------------------------------------------------------------
    | Public
    |--------------------------------------------------------------------------
    */

    /**
     * Return a page of import rows.
     *
     * @param  PlayEventImportIndexRequest $request the validated index request
     * @return JsonResponse                the standard API success envelope with pagination meta
     */
    public function __invoke(PlayEventImportIndexRequest $request): JsonResponse
    {
        /*
        |--------------------------------------------------------------------------
        | Params
        |--------------------------------------------------------------------------
        */

        $filters = new PlayEventImportFilters(
            source: $request->sourceFilter(),
        );

        $sort = $request->indexSort(
            PlayEventImportQueryConstraints::DEFAULT_SORT_COLUMN,
            PlayEventImportQueryConstraints::DEFAULT_SORT_DIRECTION,
        );
        $page = $request->safe()->integer('page', 1);
        $perPage = $request->safe()->integer('per_page', PlayEventImportQueryConstraints::DEFAULT_PER_PAGE);

        /*
        |--------------------------------------------------------------------------
        | Query
        |--------------------------------------------------------------------------
        */

        $paginator = $this->indexQuery->paginate(
            filters: $filters,
            sort: $sort,
            importFields: $request->importFields(),
            userFields: $request->userFields(),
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
            data: PlayEventImportResource::collection($paginator->items()),
            message: 'Play Event Imports Retrieved Successfully',
            meta: ['pagination' => ApiResponse::paginationMeta($paginator)],
        );
    }
}
