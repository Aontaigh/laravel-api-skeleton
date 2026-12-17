<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * What a single CSV data row did during an import.
 */
enum PlayEventLineOutcome: string
{
    /*
    |--------------------------------------------------------------------------
    | Cases
    |--------------------------------------------------------------------------
    */

    case Created = 'created';
    case SkippedDuplicate = 'skipped_duplicate';
    case SkippedInvalid = 'skipped_invalid';
}
