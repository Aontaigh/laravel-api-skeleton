<?php

declare(strict_types=1);

namespace Tests\Feature\Models;

use App\Models\Member;
use App\Models\PlayEvent;
use App\Models\PlayEventImport;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Feature tests for the Play Event ledger schema.
 */
#[CoversClass(Member::class)]
#[CoversClass(PlayEvent::class)]
#[CoversClass(PlayEventImport::class)]
final class PlayEventSchemaTest extends TestCase
{
    /*
    |--------------------------------------------------------------------------
    | Traits
    |--------------------------------------------------------------------------
    */

    use RefreshDatabase;

    /*
    |--------------------------------------------------------------------------
    | Tests
    |--------------------------------------------------------------------------
    */

    /**
     * The replay guard is a unique index on club and bet ID.
     */
    #[Test]
    public function it_has_a_unique_index_on_club_and_bet_id(): void
    {
        // Act

        $indexes = Schema::getIndexes('play_events');

        // Assert

        $matched = false;

        foreach ($indexes as $index) {
            if ($index['unique'] === true && $index['columns'] === ['club', 'bet_id']) {
                $matched = true;
            }
        }

        $this->assertTrue($matched);
    }

    /**
     * A second insert with the same club and bet ID is rejected by the database.
     */
    #[Test]
    public function it_rejects_a_second_insert_with_the_same_club_and_bet_id(): void
    {
        // Arrange

        /** @var Member $member */
        $member = Member::factory()->create();

        PlayEvent::factory()->create([
            'member_id' => $member->id,
            'card' => $member->card,
            'club' => 'ARK',
            'bet_id' => 'ARK-M12-004411',
        ]);

        // Act

        try {
            PlayEvent::factory()->create([
                'member_id' => $member->id,
                'card' => $member->card,
                'club' => 'ARK',
                'bet_id' => 'ARK-M12-004411',
            ]);
            $this->fail('A repeated club and bet ID was inserted.');
        } catch (UniqueConstraintViolationException) {
            // Assert

            $this->assertSame(1, PlayEvent::query()->count());
        }
    }
}
