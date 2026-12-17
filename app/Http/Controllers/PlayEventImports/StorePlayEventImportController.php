<?php

declare(strict_types=1);

namespace App\Http\Controllers\PlayEventImports;

use App\Actions\PlayEvents\ImportPlayEventsAction;
use App\DataTransferObjects\PlayEvents\ImportPlayEventLine;
use App\DataTransferObjects\PlayEvents\ImportPlayEventsContext;
use App\Http\Requests\PlayEventImports\StorePlayEventImportRequest;
use App\Http\Resources\PlayEventImportResource;
use App\Models\User;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/**
 * Imports a club export uploaded as `file`.
 *
 * The controller does not parse the CSV and does not call `store()`. It passes
 * PHP's temporary path into `ImportPlayEventsAction`. The client filename is
 * only a basename label.
 *
 * @example
 * POST /api/play-event-imports multipart file=club.csv
 */
final class StorePlayEventImportController
{
    /*
    |--------------------------------------------------------------------------
    | Public
    |--------------------------------------------------------------------------
    */

    /**
     * Import the uploaded CSV.
     *
     * A processed file returns 200 even when every row was skipped. File-level
     * failures throw `InvalidPlayEventImportException`, which renders as 422
     * after the Action has written a `failed` row.
     *
     * @param  StorePlayEventImportRequest $request the validated upload
     * @param  ImportPlayEventsAction      $action  the shared import Action
     * @return JsonResponse                the standardised success envelope
     */
    public function __invoke(
        StorePlayEventImportRequest $request,
        ImportPlayEventsAction $action,
    ): JsonResponse {
        /*
        |--------------------------------------------------------------------------
        | Input
        |--------------------------------------------------------------------------
        */

        $upload = $request->file('file');
        $actor = $request->user();

        if (! $upload instanceof UploadedFile || ! $actor instanceof User) {
            throw ValidationException::withMessages([
                'file' => ['File Is Required'],
            ]);
        }

        $realPath = $upload->getRealPath();
        $path = is_string($realPath) && $realPath !== '' ? $realPath : $upload->getPathname();

        $context = ImportPlayEventsContext::forUpload($actor->id, $upload->getClientOriginalName());

        /*
        |--------------------------------------------------------------------------
        | Action
        |--------------------------------------------------------------------------
        */

        $result = $action->execute($path, $context);

        /*
        |--------------------------------------------------------------------------
        | Response
        |--------------------------------------------------------------------------
        */

        return ApiResponse::success(
            data: new PlayEventImportResource($result->import),
            message: 'Play Events Imported Successfully',
            meta: [
                'errors' => $result->errors === [] ? (object) [] : $result->errors,
                'lines' => array_map(
                    static fn (ImportPlayEventLine $line): array => $line->toMeta(),
                    $result->lines,
                ),
                'errors_truncated' => $result->errorsTruncated,
                'lines_truncated' => $result->linesTruncated,
            ],
        );
    }
}
