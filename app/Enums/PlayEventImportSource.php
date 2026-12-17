<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Where a Play Event import was started.
 */
enum PlayEventImportSource: string
{
    /*
    |--------------------------------------------------------------------------
    | Cases
    |--------------------------------------------------------------------------
    */

    case Command = 'command';
    case Upload = 'upload';

    /*
    |--------------------------------------------------------------------------
    | Public
    |--------------------------------------------------------------------------
    */

    /**
     * Every source the import index filter accepts.
     *
     * @return list<string> the filterable source identifiers
     */
    public static function values(): array
    {
        return array_map(
            static fn (self $source): string => $source->value,
            self::cases(),
        );
    }
}
