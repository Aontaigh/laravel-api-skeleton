<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Members;

use App\Http\Controllers\Members\MemberIndexController;
use App\Http\Requests\Members\MemberIndexRequest;
use App\Http\Resources\MemberResource;
use App\Models\Member;
use App\Models\PlayEvent;
use App\Models\User;
use App\Policies\MemberPolicy;
use App\Queries\Members\MemberIndexQuery;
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
 * Feature tests for the Member index and points balance.
 */
#[CoversClass(MemberIndexController::class)]
#[CoversClass(MemberIndexRequest::class)]
#[CoversClass(MemberIndexQuery::class)]
#[CoversClass(MemberResource::class)]
#[CoversClass(MemberPolicy::class)]
final class MemberIndexControllerTest extends TestCase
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
     * Seed permissions and the sample Members, and enable strict Eloquent modes.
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
     * Insert the five sample plays once.
     *
     * The duplicate bet is not inserted. Points are the whole-euro floor of
     * each stake: 20, 10, 50, 7, and 25.
     *
     * @return void
     */
    private function samplePlays(): void
    {
        $this->play('VC-100231', 'ARK-M07-000981', 20);
        $this->play('VC-100231', 'ARK-M07-000982', 10);
        $this->play('VC-100877', 'ARK-M12-004410', 50);
        $this->play('VC-100877', 'ARK-M12-004411', 7);
        $this->play('VC-100452', 'ARK-M07-000983', 25);
    }

    /**
     * Insert one play with an explicit points value.
     *
     * @param  string $card   the Member card
     * @param  string $betId  the source bet ID
     * @param  int    $points the credited points
     * @return void
     */
    private function play(string $card, string $betId, int $points): void
    {
        $member = Member::query()->where('card', $card)->firstOrFail();

        PlayEvent::factory()->create([
            'member_id' => $member->id,
            'card' => $card,
            'club' => 'ARK',
            'bet_id' => $betId,
            'points' => $points,
            'stake_eur' => $points.'.00',
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | Tests
    |--------------------------------------------------------------------------
    */

    /**
     * List the three seeded cards.
     */
    #[Test]
    public function it_lists_the_seeded_members(): void
    {
        // Arrange

        /** @var User $admin */
        $admin = User::factory()->admin()->create();

        // Act

        /** @var TestResponse<JsonResponse> $response */
        $response = $this->actingAs($admin)->getJson('/api/members');

        // Assert

        $response->assertOk();
        $response->assertJsonPath('message', 'Members Retrieved Successfully');
        $data = $response->json('data');
        $this->assertIsArray($data);
        $cards = collect($data)->pluck('card')->all();
        $this->assertSame(['VC-100231', 'VC-100452', 'VC-100877'], $cards);
    }

    /**
     * Credit 30, 25, and 57 after the sample plays are inserted once.
     */
    #[Test]
    public function it_returns_the_sample_balances(): void
    {
        // Arrange

        /** @var User $admin */
        $admin = User::factory()->admin()->create();
        $this->samplePlays();

        // Act

        /** @var TestResponse<JsonResponse> $response */
        $response = $this->actingAs($admin)->getJson('/api/members');

        // Assert

        $response->assertOk();
        $data = $response->json('data');
        $this->assertIsArray($data);
        $balances = collect($data)->pluck('points_balance', 'card')->all();
        $this->assertSame(30, $balances['VC-100231']);
        $this->assertSame(25, $balances['VC-100452']);
        $this->assertSame(57, $balances['VC-100877']);
    }

    /**
     * A Member with no plays has a balance of 0.
     */
    #[Test]
    public function it_returns_zero_when_a_member_has_no_plays(): void
    {
        // Arrange

        /** @var User $admin */
        $admin = User::factory()->admin()->create();
        Member::factory()->create(['card' => 'VC-100001', 'name' => 'Member D']);

        // Act

        /** @var TestResponse<JsonResponse> $response */
        $response = $this->actingAs($admin)->getJson('/api/members?filter[card]=VC-100001');

        // Assert

        $response->assertOk();
        $response->assertJsonPath('data.0.card', 'VC-100001');
        $response->assertJsonPath('data.0.points_balance', 0);
    }

    /**
     * Omit the balance when the fieldset does not ask for it.
     */
    #[Test]
    public function it_omits_the_balance_when_the_fieldset_does_not_ask_for_it(): void
    {
        // Arrange

        /** @var User $admin */
        $admin = User::factory()->admin()->create();

        // Act

        /** @var TestResponse<JsonResponse> $response */
        $response = $this->actingAs($admin)->getJson('/api/members?fields[members]=card');

        // Assert

        $response->assertOk();
        $row = $response->json('data.0');
        $this->assertIsArray($row);
        $this->assertArrayHasKey('card', $row);
        $this->assertArrayNotHasKey('points_balance', $row);
    }

    /**
     * Reject a field that is not on the allow-list.
     */
    #[Test]
    public function it_rejects_an_unknown_field(): void
    {
        // Arrange

        /** @var User $admin */
        $admin = User::factory()->admin()->create();

        // Act

        /** @var TestResponse<JsonResponse> $response */
        $response = $this->actingAs($admin)->getJson('/api/members?fields[members]=points');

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
        $response = $this->getJson('/api/members');

        // Assert

        $response->assertUnauthorized();
    }

    /**
     * Deny a User who does not hold `members.list`.
     */
    #[Test]
    public function it_denies_users_without_the_list_permission(): void
    {
        // Arrange

        /** @var User $user */
        $user = User::factory()->user()->create();

        // Act

        /** @var TestResponse<JsonResponse> $response */
        $response = $this->actingAs($user)->getJson('/api/members');

        // Assert

        $response->assertForbidden();
    }

    /**
     * Reject an empty card filter instead of listing every Member.
     */
    #[Test]
    public function it_rejects_a_blank_card_filter(): void
    {
        // Arrange

        /** @var User $admin */
        $admin = User::factory()->admin()->create();

        // Act

        /** @var TestResponse<JsonResponse> $response */
        $response = $this->actingAs($admin)->getJson('/api/members?filter[card]=');

        // Assert

        $response->assertUnprocessable();
    }
}
