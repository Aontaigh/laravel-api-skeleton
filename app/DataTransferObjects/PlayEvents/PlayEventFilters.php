<?php

declare(strict_types=1);

namespace App\DataTransferObjects\PlayEvents;

/**
 * Validated Play Event index filter parameters.
 */
final readonly class PlayEventFilters
{
    /*
    |--------------------------------------------------------------------------
    | Constructor
    |--------------------------------------------------------------------------
    */

    /**
     * Create a new PlayEventFilters.
     *
     * @param string|null $card exact card match, or null when omitted
     * @param string|null $club exact club match, or null when omitted
     */
    public function __construct(
        public ?string $card = null,
        public ?string $club = null,
    ) {}
}
