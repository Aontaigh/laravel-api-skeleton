<?php

declare(strict_types=1);

namespace Tests\Feature\Actions\PlayEvents;

use App\Actions\PlayEvents\CreatePlayEventAction;
use App\DataTransferObjects\PlayEvents\CreatePlayEventData;
use App\Exceptions\DuplicatePlayEventException;
use App\Models\PlayEvent;
use App\Support\Points;
use Database\Seeders\MemberSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Feature tests for recording one Play Event.
 */
#[CoversClass(CreatePlayEventAction::class)]
#[CoversClass(CreatePlayEventData::class)]
#[CoversClass(DuplicatePlayEventException::class)]
#[CoversClass(Points::class)]
final class CreatePlayEventActionTest extends TestCase
{
    /*
    |--------------------------------------------------------------------------
    | Traits
    |--------------------------------------------------------------------------
    */

    use RefreshDatabase;

    /*
    |--------------------------------------------------------------------------
    | Setup / Teardown
    |--------------------------------------------------------------------------
    */

    /**
     * Seed the sample Members.
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MemberSeeder::class);
    }

    /**
     * The sample's 7.50 bet.
     *
     * @return CreatePlayEventData the bet
     */
    private function bet(): CreatePlayEventData
    {
        return new CreatePlayEventData(
            club: 'ARK',
            machine: 'M12',
            betId: 'ARK-M12-004411',
            card: 'VC-100877',
            playedAt: '2026-12-08T20:16:30',
            stakeEur: '7.50',
            status: 'ok',
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Tests
    |--------------------------------------------------------------------------
    */

    /**
     * Store one row and credit 7 points for a stake of 7.50.
     */
    #[Test]
    public function it_stores_one_row_and_credits_whole_euros(): void
    {
        // Arrange

        $action = app(CreatePlayEventAction::class);

        // Act

        $playEvent = $action->execute($this->bet());

        // Assert

        $this->assertSame(7, $playEvent->points);
        $this->assertSame(1, PlayEvent::query()->count());
        $this->assertDatabaseHas('play_events', [
            'bet_id' => 'ARK-M12-004411',
            'points' => 7,
            'card' => 'VC-100877',
        ]);
    }

    /**
     * Refuse a second call for the same club and bet ID, and leave the first row.
     */
    #[Test]
    public function it_refuses_a_repeated_bet_and_leaves_one_row(): void
    {
        // Arrange

        $action = app(CreatePlayEventAction::class);
        $action->execute($this->bet());

        // Act

        try {
            $action->execute($this->bet());
            $this->fail('A repeated bet was recorded.');
        } catch (DuplicatePlayEventException $exception) {
            // Assert

            $this->assertSame('Play Event Already Recorded', $exception->getMessage());
            $this->assertSame(1, PlayEvent::query()->count());
        }
    }
}
