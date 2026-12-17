<?php

declare(strict_types=1);

namespace App\DataTransferObjects\Members;

/**
 * Validated Member index filter parameters.
 */
final readonly class MemberFilters
{
    /*
    |--------------------------------------------------------------------------
    | Constructor
    |--------------------------------------------------------------------------
    */

    /**
     * Create a new MemberFilters.
     *
     * @param string|null $card exact card match, or null when omitted
     */
    public function __construct(
        public ?string $card = null,
    ) {}
}
