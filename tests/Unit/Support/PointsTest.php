<?php

declare(strict_types=1);

namespace Tests\Unit\Support;

use App\Support\Points;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\UnitTestCase;

/**
 * Unit tests for the whole-euro points conversion.
 *
 * `0.99` credits 0 points. That is the formula, not a bug: the request accepts
 * any stake from `0.01` to `99999999.99` with at most two decimal places, and
 * the cast drops the cents. Stakes under one euro are valid and credit nothing.
 */
#[CoversClass(Points::class)]
final class PointsTest extends UnitTestCase
{
    /*
    |--------------------------------------------------------------------------
    | Tests
    |--------------------------------------------------------------------------
    */

    /**
     * Truncate a non-negative stake toward zero.
     */
    #[Test]
    #[DataProvider('stakeProvider')]
    public function it_credits_whole_euros_and_drops_the_remainder(string $stake, int $points): void
    {
        // Act

        $credited = Points::fromStakeEuros($stake);

        // Assert

        $this->assertSame($points, $credited);
    }

    /*
    |--------------------------------------------------------------------------
    | Data Providers
    |--------------------------------------------------------------------------
    */

    /**
     * Stakes mapped to the points the cast produces.
     *
     * `0.99` is included so a later change cannot start crediting a point for
     * a stake under one euro without this test failing.
     *
     * @return array<string, array{0: string, 1: int}>
     */
    public static function stakeProvider(): array
    {
        return [
            'twenty euros' => ['20.00', 20],
            'ten without decimals' => ['10', 10],
            'seven euros and fifty cents' => ['7.50', 7],
            'seven euros and one digit' => ['7.5', 7],
            'under one euro' => ['0.99', 0],
        ];
    }
}
