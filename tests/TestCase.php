<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Tests\Concerns\AssertsApiEnvelope;

abstract class TestCase extends BaseTestCase
{
    /*
    |--------------------------------------------------------------------------
    | Traits
    |--------------------------------------------------------------------------
    */

    use AssertsApiEnvelope;

    /**
     * Fail the test when a class without a database trait queries the database.
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();

        $databaseTraits = [
            RefreshDatabase::class,
            DatabaseMigrations::class,
            DatabaseTransactions::class,
            DatabaseTruncation::class,
        ];

        if (array_intersect($databaseTraits, class_uses_recursive(static::class)) === []) {
            $this->expectsDatabaseQueryCount(0);
        }
    }
}
