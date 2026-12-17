<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\PlayEvents;

use App\Actions\PlayEvents\CreatePlayEventAction;
use App\Http\Controllers\PlayEvents\StorePlayEventController;
use App\Http\Requests\PlayEvents\StorePlayEventRequest;
use App\Http\Resources\PlayEventResource;
use App\Models\PlayEvent;
use App\Models\User;
use App\Policies\PlayEventPolicy;
use Database\Seeders\MemberSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\JsonResponse;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Feature tests for recording a Play Event over HTTP.
 */
#[CoversClass(StorePlayEventController::class)]
#[CoversClass(StorePlayEventRequest::class)]
#[CoversClass(CreatePlayEventAction::class)]
#[CoversClass(PlayEventResource::class)]
#[CoversClass(PlayEventPolicy::class)]
final class StorePlayEventControllerTest extends TestCase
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
     * Seed roles and the sample Members.
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(MemberSeeder::class);
    }

    /**
     * A valid single-bet payload.
     *
     * @return array<string, string>
     */
    private function payload(): array
    {
        return [
            'club' => 'ARK',
            'machine' => 'M12',
            'bet_id' => 'ARK-M12-004411',
            'card' => 'VC-100877',
            'played_at' => '2026-12-08T20:16:30',
            'stake_eur' => '7.50',
            'status' => 'ok',
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Tests
    |--------------------------------------------------------------------------
    */

    /*
     * Mutation Tests
     * --------------
     */

    /**
     * Record a bet and return 201.
     */
    #[Test]
    public function it_records_a_play_event(): void
    {
        // Arrange

        /** @var User $admin */
        $admin = User::factory()->admin()->create();

        // Act

        /** @var TestResponse<JsonResponse> $response */
        $response = $this->actingAs($admin)->postJson('/api/play-events', $this->payload());

        // Assert

        $response->assertCreated();
        $response->assertJsonPath('message', 'Play Event Created Successfully');
        $response->assertJsonPath('data.bet_id', 'ARK-M12-004411');
        $response->assertJsonPath('data.user_id', $admin->id);
        $response->assertJsonPath('data.play_event_import_id', null);
        $this->assertDatabaseHas('play_events', [
            'bet_id' => 'ARK-M12-004411',
            'user_id' => $admin->id,
            'play_event_import_id' => null,
        ]);
        $response->assertJsonPath('data.points', 7);
        $response->assertJsonPath('data.stake_eur', '7.50');
        $this->assertSame(1, PlayEvent::query()->count());
    }

    /**
     * Refuse the same bet a second time and leave the first row.
     */
    #[Test]
    public function it_refuses_a_repeated_bet(): void
    {
        // Arrange

        /** @var User $admin */
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->postJson('/api/play-events', $this->payload())->assertCreated();

        // Act

        /** @var TestResponse<JsonResponse> $response */
        $response = $this->actingAs($admin)->postJson('/api/play-events', $this->payload());

        // Assert

        $response->assertStatus(409);
        $response->assertJsonPath('message', 'Play Event Already Recorded');
        $this->assertSame(1, PlayEvent::query()->count());
    }

    /**
     * Reject a card that is not a Member.
     */
    #[Test]
    public function it_rejects_an_unknown_card(): void
    {
        // Arrange

        /** @var User $admin */
        $admin = User::factory()->admin()->create();
        $payload = $this->payload();
        $payload['card'] = 'VC-999999';

        // Act

        /** @var TestResponse<JsonResponse> $response */
        $response = $this->actingAs($admin)->postJson('/api/play-events', $payload);

        // Assert

        $response->assertUnprocessable();
        $response->assertJsonPath('meta.errors.card.0', 'Card VC-999999 Is Not a Member');
        $this->assertSame(0, PlayEvent::query()->count());
    }

    /**
     * Reject a blank card and create nothing.
     */
    #[Test]
    public function it_rejects_a_blank_card(): void
    {
        // Arrange

        /** @var User $admin */
        $admin = User::factory()->admin()->create();
        $payload = $this->payload();
        $payload['card'] = '';

        // Act

        /** @var TestResponse<JsonResponse> $response */
        $response = $this->actingAs($admin)->postJson('/api/play-events', $payload);

        // Assert

        $response->assertUnprocessable();
        $response->assertJsonPath('meta.errors.card.0', 'Card Is Required');
        $this->assertSame(0, PlayEvent::query()->count());
    }

    /**
     * Reject a stake with more than two decimal places.
     */
    #[Test]
    public function it_rejects_a_stake_with_too_many_decimal_places(): void
    {
        // Arrange

        /** @var User $admin */
        $admin = User::factory()->admin()->create();
        $payload = $this->payload();
        $payload['stake_eur'] = '7.501';

        // Act

        /** @var TestResponse<JsonResponse> $response */
        $response = $this->actingAs($admin)->postJson('/api/play-events', $payload);

        // Assert

        $response->assertUnprocessable();
        $response->assertJsonPath('meta.errors.stake_eur.0', 'Stake 7.501 Must Have at Most 2 Decimal Places');
        $this->assertSame(0, PlayEvent::query()->count());
    }

    /*
     * Authentication Tests
     * --------------------
     */

    /**
     * Deny unauthenticated requests.
     */
    #[Test]
    public function it_denies_unauthenticated_requests(): void
    {
        // Act

        /** @var TestResponse<JsonResponse> $response */
        $response = $this->postJson('/api/play-events', $this->payload());

        // Assert

        $response->assertUnauthorized();
    }

    /*
     * Authorisation Tests
     * -------------------
     */

    /**
     * Deny Managers: they hold `play-events.list` but not `play-events.create`.
     */
    #[Test]
    public function it_denies_managers(): void
    {
        // Arrange

        /** @var User $manager */
        $manager = User::factory()->manager()->create();

        // Act

        /** @var TestResponse<JsonResponse> $response */
        $response = $this->actingAs($manager)->postJson('/api/play-events', $this->payload());

        // Assert

        $response->assertForbidden();
    }
}
