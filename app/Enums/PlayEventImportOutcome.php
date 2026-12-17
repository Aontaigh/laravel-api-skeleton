<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Whether a Play Event import processed rows or failed before any insert.
 */
enum PlayEventImportOutcome: string
{
    /*
    |--------------------------------------------------------------------------
    | Cases
    |--------------------------------------------------------------------------
    */

    case Imported = 'imported';
    case Failed = 'failed';

    /*
    |--------------------------------------------------------------------------
    | Public
    |--------------------------------------------------------------------------
    */

    /**
     * Every outcome value stored on an import row.
     *
     * @return list<string> the outcome identifiers
     */
    public static function values(): array
    {
        return array_map(
            static fn (self $outcome): string => $outcome->value,
            self::cases(),
        );
    }
}
