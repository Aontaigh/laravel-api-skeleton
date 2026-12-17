<?php

declare(strict_types=1);

namespace App\DataTransferObjects\PlayEvents;

use App\Models\PlayEventImport;

/**
 * The audit row and the per-row report for a file that was processed.
 *
 * File-level failures throw instead of returning this. Duplicate rows are lines,
 * not entries in `errors`.
 */
final readonly class ImportPlayEventsResult
{
    /*
    |--------------------------------------------------------------------------
    | Constructor
    |--------------------------------------------------------------------------
    */

    /**
     * Create a new ImportPlayEventsResult.
     *
     * @param PlayEventImport           $import          the saved `imported` audit row
     * @param list<ImportPlayEventLine> $lines           created, duplicate, and reported invalid lines
     * @param array<string, string>     $errors          `rows.{n}.{column}` messages, capped at 50
     * @param bool                      $errorsTruncated true when more than 50 cell errors existed
     * @param bool                      $linesTruncated  true when more than 50 outcome lines existed
     */
    public function __construct(
        public PlayEventImport $import,
        public array $lines,
        public array $errors,
        public bool $errorsTruncated,
        public bool $linesTruncated,
    ) {}
}
