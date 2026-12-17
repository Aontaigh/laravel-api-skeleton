<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Http\Resources\Concerns\SerialisesSparseAttributes;
use App\Models\Member;
use App\Support\ApiDateTime;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * API representation of a Member.
 *
 * Every attribute is conditional on the sparse fieldset. `points_balance` is
 * present when the query attached the sum. A null sum is 0, which is a Member
 * with no plays, not an empty list and not a 422.
 *
 * @property-read Member $resource
 */
final class MemberResource extends JsonResource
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
     * Transform the Member into its API shape.
     *
     * @param  Request              $request the inbound HTTP request
     * @return array<string, mixed> the serialised Member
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
            'name' => $this->whenAttributeSelected(
                'name',
                fn (): string => $this->resource->name,
            ),
            'points_balance' => $this->when(
                array_key_exists('points_balance', $this->resource->getAttributes()),
                fn (): int => $this->balance(),
            ),
            'created_at' => $this->whenAttributeSelected(
                'created_at',
                fn (): ?string => ApiDateTime::serialize($this->resource->created_at),
            ),
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Private
    |--------------------------------------------------------------------------
    */

    /**
     * The points sum, with a null aggregate read as zero.
     *
     * MySQL's `SUM` of no rows is NULL. The attribute is still selected, so the
     * key stays in the payload and the value is 0.
     *
     * @return int the balance
     */
    private function balance(): int
    {
        $balance = $this->resource->getAttribute('points_balance');

        if (is_int($balance)) {
            return $balance;
        }

        if (is_string($balance) && is_numeric($balance)) {
            return (int) $balance;
        }

        return 0;
    }
}
