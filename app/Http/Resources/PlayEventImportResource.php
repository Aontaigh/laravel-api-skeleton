<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Http\Resources\Concerns\SerialisesSparseAttributes;
use App\Models\PlayEventImport;
use App\Models\User;
use App\Support\ApiDateTime;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * API representation of a Play Event import audit row.
 *
 * Every attribute is conditional on the sparse fieldset. `user_id` is not a
 * field. There is no file body and no filesystem path. Cell messages are not
 * stored on the row.
 *
 * @property-read PlayEventImport $resource
 */
final class PlayEventImportResource extends JsonResource
{
    /*
    |--------------------------------------------------------------------------
    | Traits
    |--------------------------------------------------------------------------
    */

    use SerialisesSparseAttributes;

    /*
    |--------------------------------------------------------------------------
    | Public
    |--------------------------------------------------------------------------
    */

    /**
     * Transform the import row into its API shape.
     *
     * @param  Request              $request the inbound HTTP request
     * @return array<string, mixed> the serialised import
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->whenAttributeSelected(
                'id',
                fn (): int => $this->resource->id,
            ),
            'source' => $this->whenAttributeSelected(
                'source',
                fn (): string => $this->resource->source->value,
            ),
            'original_filename' => $this->whenAttributeSelected(
                'original_filename',
                fn (): ?string => $this->resource->original_filename,
            ),
            'outcome' => $this->whenAttributeSelected(
                'outcome',
                fn (): string => $this->resource->outcome->value,
            ),
            'created_count' => $this->whenAttributeSelected(
                'created_count',
                fn (): int => $this->resource->created_count,
            ),
            'skipped_duplicate_count' => $this->whenAttributeSelected(
                'skipped_duplicate_count',
                fn (): int => $this->resource->skipped_duplicate_count,
            ),
            'skipped_invalid_count' => $this->whenAttributeSelected(
                'skipped_invalid_count',
                fn (): int => $this->resource->skipped_invalid_count,
            ),
            'message' => $this->whenAttributeSelected(
                'message',
                fn (): ?string => $this->resource->message,
            ),
            'created_at' => $this->whenAttributeSelected(
                'created_at',
                fn (): ?string => ApiDateTime::serialize($this->resource->created_at),
            ),

            /*
             * Relations
             *
             * Only present when `include=user` was eager-loaded. Null for a
             * command import, which has no User.
             */
            'user' => $this->whenLoaded(
                'user',
                function (): ?UserReferenceResource {
                    $user = $this->resource->user;

                    return $user instanceof User ? new UserReferenceResource($user) : null;
                },
            ),
        ];
    }
}
