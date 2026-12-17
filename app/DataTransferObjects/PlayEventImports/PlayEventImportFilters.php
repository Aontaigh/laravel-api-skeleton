<?php

declare(strict_types=1);

namespace App\DataTransferObjects\PlayEventImports;

/**
 * Validated Play Event import index filter parameters.
 */
final readonly class PlayEventImportFilters
{
    /*
    |--------------------------------------------------------------------------
    | Constructor
    |--------------------------------------------------------------------------
    */

    /**
     * Create a new PlayEventImportFilters.
     *
     * @param string|null $source `command` or `upload`, or null when omitted
     */
    public function __construct(
        public ?string $source = null,
    ) {}
}
