<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Http\Resources\Concerns\SerialisesSparseAttributes;
use App\Models\Member;
use App\Models\PlayEvent;
use App\Support\ApiDateTime;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * API representation of a Play Event.
 *
 * Every attribute is conditional on the sparse fieldset. `member_id` is not a
 * field. The Member is present only when `include=member` loaded it.
 *
 * @property-read PlayEvent $resource
 */
final class PlayEventResource extends JsonResource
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
     * Transform the Play Event into its API shape.
     *
     * `stake_eur` stays a decimal string. `points` is the whole-euro integer
     * stored on the same insert.
     *
     * @param  Request              $request the inbound HTTP request
     * @return array<string, mixed> the serialised Play Event
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->whenAttributeSelected(
                'id',
                fn (): int => $this->resource->id,
            ),
            'card' => $this->whenAttributeSelected(
                'card',
                fn (): string => $this->resource->card,
            ),
            'club' => $this->whenAttributeSelected(
                'club',
                fn (): string => $this->resource->club,
            ),
            'machine' => $this->whenAttributeSelected(
                'machine',
                fn (): string => $this->resource->machine,
            ),
            'bet_id' => $this->whenAttributeSelected(
                'bet_id',
                fn (): string => $this->resource->bet_id,
            ),
            'played_at' => $this->whenAttributeSelected(
                'played_at',
                fn (): ?string => ApiDateTime::serialize($this->resource->played_at),
            ),
            'stake_eur' => $this->whenAttributeSelected(
                'stake_eur',
                fn (): string => $this->resource->stake_eur,
            ),
            'points' => $this->whenAttributeSelected(
                'points',
                fn (): int => $this->resource->points,
            ),
            'status' => $this->whenAttributeSelected(
                'status',
                fn (): string => $this->resource->status,
            ),
            'user_id' => $this->whenAttributeSelected(
                'user_id',
                fn (): ?int => $this->resource->user_id,
            ),
            'play_event_import_id' => $this->whenAttributeSelected(
                'play_event_import_id',
                fn (): ?int => $this->resource->play_event_import_id,
            ),
            'created_at' => $this->whenAttributeSelected(
                'created_at',
                fn (): ?string => ApiDateTime::serialize($this->resource->created_at),
            ),

            /*
             * Relations
             *
             * Only present when `include=member` was eager-loaded.
             */
            'member' => $this->whenLoaded(
                'member',
                function (): ?MemberResource {
                    $member = $this->resource->member;

                    return $member instanceof Member ? new MemberResource($member) : null;
                },
            ),
        ];
    }
}
