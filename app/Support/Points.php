<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Converts a validated euro stake into whole points.
 *
 * The cast truncates a non-negative numeric string toward zero, which is the
 * whole-euro floor. `ext-bcmath` is not declared in `composer.json`, so this
 * does not call `bcmul`. The request has already limited the stake to a
 * non-negative decimal with at most two places.
 */
final class Points
{
    /*
    |--------------------------------------------------------------------------
    | Public
    |--------------------------------------------------------------------------
    */

    /**
     * Credit whole euros and drop the remainder.
     *
     * `20.00` becomes 20. `7.50` becomes 7. `0.99` becomes 0, and the request
     * still accepts that stake because the minimum is `0.01`, not one euro.
     *
     * @param  string $stake the validated `stake_eur` decimal string
     * @return int    the points to store on the same insert as the bet
     */
    public static function fromStakeEuros(string $stake): int
    {
        return (int) $stake;
    }
}
