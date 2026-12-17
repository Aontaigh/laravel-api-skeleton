<?php

declare(strict_types=1);

namespace App\Http\Controllers\PlayEvents;

use App\Actions\PlayEvents\CreatePlayEventAction;
use App\DataTransferObjects\PlayEvents\CreatePlayEventData;
use App\Http\Requests\PlayEvents\StorePlayEventRequest;
use App\Http\Resources\PlayEventResource;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

/**
 * Records one Play Event.
 *
 * @example
 * POST /api/play-events {"club":"ARK","machine":"M07","bet_id":"ARK-M07-000981","card":"VC-100231","played_at":"2026-12-08T19:02:11","stake_eur":"20.00","status":"ok"}
 */
final class StorePlayEventController
{
    /*
    |--------------------------------------------------------------------------
    | Public
    |--------------------------------------------------------------------------
    */

    /**
     * Record a Play Event.
     *
     * A repeated `(club, bet_id)` is refused by the unique index and rendered
     * as 409. This endpoint does not dispatch a webhook.
     *
     * @param  StorePlayEventRequest $request the validated creation request
     * @param  CreatePlayEventAction $action  the create-play-event Action
     * @return JsonResponse          the standardised success envelope
     */
    public function __invoke(
        StorePlayEventRequest $request,
        CreatePlayEventAction $action,
    ): JsonResponse {
        /*
        |--------------------------------------------------------------------------
        | Input
        |--------------------------------------------------------------------------
        */

        $input = $request->safe();

        $data = new CreatePlayEventData(
            club: $input->string('club')->toString(),
            machine: $input->string('machine')->toString(),
            betId: $input->string('bet_id')->toString(),
            card: $input->string('card')->toString(),
            playedAt: $input->string('played_at')->toString(),
            stakeEur: $input->string('stake_eur')->toString(),
            status: $input->string('status')->toString(),
        );

        /*
        |--------------------------------------------------------------------------
        | Action
        |--------------------------------------------------------------------------
        */

        $playEvent = $action->execute($data, $request->user()?->id);

        /*
        |--------------------------------------------------------------------------
        | Response
        |--------------------------------------------------------------------------
        */

        return ApiResponse::success(
            data: new PlayEventResource($playEvent),
            message: 'Play Event Created Successfully',
            statusCode: 201,
        );
    }
}
