<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\PlayEvents;

use App\Http\Controllers\PlayEvents\PlayEventIndexController;
use App\Http\Requests\PlayEvents\PlayEventIndexRequest;
use App\Http\Resources\PlayEventResource;
use App\Models\Member;
use App\Models\PlayEvent;
use App\Models\User;
use App\Policies\PlayEventPolicy;
use App\Queries\PlayEvents\PlayEventIndexQuery;
use Database\Seeders\MemberSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\JsonResponse;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Feature tests for the Play Event index.
 */
#[CoversClass(PlayEventIndexController::class)]
#[CoversClass(PlayEventIndexRequest::class)]
#[CoversClass(PlayEventIndexQuery::class)]
#[CoversClass(PlayEventResource::class)]
#[CoversClass(PlayEventPolicy::class)]
final class PlayEventIndexControllerTest extends TestCase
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
     * Seed permissions and enable strict Eloquent modes.
     *
     * A sparse fieldset must not read a column the fieldset left out.
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();

        Model::preventLazyLoading();
        Model::preventAccessingMissingAttributes();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(MemberSeeder::class);
    }

    /**
     * Restore the global strict-mode flags so they do not leak into other suites.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        Model::preventLazyLoading(false);
        Model::preventAccessingMissingAttributes(false);

        parent::tearDown();
    }

    /**
     * Insert one play for a Member.
     *
     * @param  Member    $member   the Member the bet belongs to
     * @param  string    $betId    the source bet ID
     * @param  string    $playedAt the stored play time
     * @return PlayEvent the created row
     */
    private function play(Member $member, string $betId, string $playedAt): PlayEvent
    {
        return PlayEvent::factory()->create([
            'member_id' => $member->id,
            'card' => $member->card,
            'club' => 'ARK',
            'bet_id' => $betId,
            'played_at' => $playedAt,
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | Tests
    |--------------------------------------------------------------------------
    */

    /**
     * List newest plays first.
     */
    #[Test]
    public function it_lists_newest_plays_first(): void
    {
        // Arrange

        /** @var User $admin */
        $admin = User::factory()->admin()->create();
        $member = Member::query()->where('card', 'VC-100877')->firstOrFail();
        $this->play($member, 'ARK-M12-004410', '2026-12-08 20:15:03');
        $this->play($member, 'ARK-M12-004411', '2026-12-08 20:16:30');

        // Act

        /** @var TestResponse<JsonResponse> $response */
        $response = $this->actingAs($admin)->getJson('/api/play-events');

        // Assert

        $response->assertOk();
        $response->assertJsonPath('message', 'Play Events Retrieved Successfully');
        $response->assertJsonPath('data.0.bet_id', 'ARK-M12-004411');
        $response->assertJsonPath('data.1.bet_id', 'ARK-M12-004410');
    }

    /**
     * Filter to the two plays for one card.
     */
    #[Test]
    public function it_filters_by_card(): void
    {
        // Arrange

        /** @var User $admin */
        $admin = User::factory()->admin()->create();
        $member = Member::query()->where('card', 'VC-100877')->firstOrFail();
        $other = Member::query()->where('card', 'VC-100231')->firstOrFail();
        $this->play($member, 'ARK-M12-004410', '2026-12-08 20:15:03');
        $this->play($member, 'ARK-M12-004411', '2026-12-08 20:16:30');
        $this->play($other, 'ARK-M07-000981', '2026-12-08 19:02:11');

        // Act

        /** @var TestResponse<JsonResponse> $response */
        $response = $this->actingAs($admin)->getJson('/api/play-events?filter[card]=VC-100877');

        // Assert

        $response->assertOk();
        $response->assertJsonCount(2, 'data');
    }

    /**
     * An unknown card filter is an empty 200, not a 404.
     */
    #[Test]
    public function it_returns_an_empty_page_for_an_unknown_card(): void
    {
        // Arrange

        /** @var User $admin */
        $admin = User::factory()->admin()->create();

        // Act

        /** @var TestResponse<JsonResponse> $response */
        $response = $this->actingAs($admin)->getJson('/api/play-events?filter[card]=VC-999999');

        // Assert

        $response->assertOk();
        $response->assertJsonPath('data', []);
    }

    /**
     * Include the Member name when asked.
     */
    #[Test]
    public function it_includes_the_member_name(): void
    {
        // Arrange

        /** @var User $admin */
        $admin = User::factory()->admin()->create();
        $member = Member::query()->where('card', 'VC-100877')->firstOrFail();
        $this->play($member, 'ARK-M12-004411', '2026-12-08 20:16:30');

        // Act

        /** @var TestResponse<JsonResponse> $response */
        $response = $this->actingAs($admin)->getJson('/api/play-events?include=member');

        // Assert

        $response->assertOk();
        $response->assertJsonPath('data.0.member.name', 'Member C');
    }

    /**
     * Reject a filter key outside the allow-list.
     */
    #[Test]
    public function it_rejects_an_unknown_filter(): void
    {
        // Arrange

        /** @var User $admin */
        $admin = User::factory()->admin()->create();

        // Act

        /** @var TestResponse<JsonResponse> $response */
        $response = $this->actingAs($admin)->getJson('/api/play-events?filter[nope]=1');

        // Assert

        $response->assertUnprocessable();
    }

    /**
     * Reject an empty card filter instead of listing every Play Event.
     */
    #[Test]
    public function it_rejects_a_blank_card_filter(): void
    {
        // Arrange

        /** @var User $admin */
        $admin = User::factory()->admin()->create();

        // Act

        /** @var TestResponse<JsonResponse> $response */
        $response = $this->actingAs($admin)->getJson('/api/play-events?filter[card]=');

        // Assert

        $response->assertUnprocessable();
    }

    /**
     * Reject an include outside the allow-list.
     */
    #[Test]
    public function it_rejects_an_unknown_include(): void
    {
        // Arrange

        /** @var User $admin */
        $admin = User::factory()->admin()->create();

        // Act

        /** @var TestResponse<JsonResponse> $response */
        $response = $this->actingAs($admin)->getJson('/api/play-events?include=other');

        // Assert

        $response->assertUnprocessable();
    }

    /**
     * Return only the columns named in the fieldset.
     */
    #[Test]
    public function it_returns_only_the_requested_fields(): void
    {
        // Arrange

        /** @var User $admin */
        $admin = User::factory()->admin()->create();
        $member = Member::query()->where('card', 'VC-100877')->firstOrFail();
        $this->play($member, 'ARK-M12-004411', '2026-12-08 20:16:30');

        // Act

        /** @var TestResponse<JsonResponse> $response */
        $response = $this->actingAs($admin)->getJson('/api/play-events?fields[play_events]=card,points');

        // Assert

        $response->assertOk();
        $row = $response->json('data.0');
        $this->assertIsArray($row);
        $this->assertSame(['card', 'points'], array_keys($row));
    }

    /**
     * Reject a request for the foreign key.
     */
    #[Test]
    public function it_rejects_member_id_as_a_field(): void
    {
        // Arrange

        /** @var User $admin */
        $admin = User::factory()->admin()->create();

        // Act

        /** @var TestResponse<JsonResponse> $response */
        $response = $this->actingAs($admin)->getJson('/api/play-events?fields[play_events]=member_id');

        // Assert

        $response->assertUnprocessable();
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
        $response = $this->getJson('/api/play-events');

        // Assert

        $response->assertUnauthorized();
    }

    /*
     * Authorisation Tests
     * -------------------
     */

    /**
     * Deny a User who does not hold `play-events.list`.
     */
    #[Test]
    public function it_denies_users_without_the_list_permission(): void
    {
        // Arrange

        /** @var User $user */
        $user = User::factory()->user()->create();

        // Act

        /** @var TestResponse<JsonResponse> $response */
        $response = $this->actingAs($user)->getJson('/api/play-events');

        // Assert

        $response->assertForbidden();
    }
}
