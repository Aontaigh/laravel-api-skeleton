<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/**
 * Thrown when a Play Event insert loses the `(club, bet_id)` unique index.
 *
 * A `409` `HttpException` would render as `Conflict` through the generic HTTP
 * renderer. This type exists so the envelope can name the replay. The catch
 * sits outside the insert transaction, after the database has rolled the
 * losing statement back.
 */
final class DuplicatePlayEventException extends RuntimeException
{
    /*
    |--------------------------------------------------------------------------
    | Constructor
    |--------------------------------------------------------------------------
    */

    /**
     * Create a new DuplicatePlayEventException.
     */
    public function __construct()
    {
        parent::__construct('Play Event Already Recorded');
    }
}
