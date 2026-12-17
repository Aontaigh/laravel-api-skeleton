<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\PlayEventImports;

use App\Enums\PlayEventImportSource;
use App\Http\Controllers\PlayEventImports\PlayEventImportIndexController;
use App\Http\Requests\PlayEventImports\PlayEventImportIndexRequest;
use App\Http\Resources\PlayEventImportResource;
use App\Models\PlayEventImport;
use App\Models\User;
use App\Policies\PlayEventImportPolicy;
use App\Queries\PlayEventImports\PlayEventImportIndexQuery;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\JsonResponse;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Feature tests for the Play Event import index.
 */
#[CoversClass(PlayEventImportIndexController::class)]
#[CoversClass(PlayEventImportIndexRequest::class)]
#[CoversClass(PlayEventImportIndexQuery::class)]
#[CoversClass(PlayEventImportResource::class)]
#[CoversClass(PlayEventImportPolicy::class)]
final class PlayEventImportIndexControllerTest extends TestCase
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
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();

        Model::preventLazyLoading();
        Model::preventAccessingMissingAttributes();

        $this->seed(RolesAndPermissionsSeeder::class);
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

    /*
    |--------------------------------------------------------------------------
    | Tests
    |--------------------------------------------------------------------------
    */

    /**
     * List newest imports first, with a null User on the command row.
     */
    #[Test]
    public function it_lists_newest_imports_first(): void
    {
        // Arrange

        /** @var User $admin */
        $admin = User::factory()->admin()->create();
        PlayEventImport::factory()->command()->create([
            'original_filename' => 'command.csv',
            'created_at' => '2026-12-08 19:00:00',
        ]);
        PlayEventImport::factory()->create([
            'user_id' => $admin->id,
            'source' => PlayEventImportSource::Upload,
            'original_filename' => 'upload.csv',
            'created_at' => '2026-12-08 20:00:00',
        ]);

        // Act

        /** @var TestResponse<JsonResponse> $response */
        $response = $this->actingAs($admin)->getJson('/api/play-event-imports?include=user');

        // Assert

        $response->assertOk();
        $response->assertJsonPath('message', 'Play Event Imports Retrieved Successfully');
        $response->assertJsonPath('data.0.original_filename', 'upload.csv');
        $response->assertJsonPath('data.0.user.name', $admin->name);
        $response->assertJsonPath('data.1.original_filename', 'command.csv');
        $response->assertJsonPath('data.1.user', null);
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
        PlayEventImport::factory()->create(['user_id' => $admin->id]);

        // Act

        /** @var TestResponse<JsonResponse> $response */
        $response = $this->actingAs($admin)->getJson(
            '/api/play-event-imports?fields[play_event_imports]=outcome,created_count',
        );

        // Assert

        $response->assertOk();
        $row = $response->json('data.0');
        $this->assertIsArray($row);
        $this->assertSame(['outcome', 'created_count'], array_keys($row));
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
        $response = $this->getJson('/api/play-event-imports');

        // Assert

        $response->assertUnauthorized();
    }

    /*
     * Authorisation Tests
     * -------------------
     */

    /**
     * Deny a User who does not hold `play-event-imports.list`.
     */
    #[Test]
    public function it_denies_users_without_the_list_permission(): void
    {
        // Arrange

        /** @var User $user */
        $user = User::factory()->user()->create();

        // Act

        /** @var TestResponse<JsonResponse> $response */
        $response = $this->actingAs($user)->getJson('/api/play-event-imports');

        // Assert

        $response->assertForbidden();
    }

    /**
     * Reject `user_id` as a sparse field. It is selected for the include only.
     */
    #[Test]
    public function it_rejects_user_id_as_a_field(): void
    {
        // Arrange

        /** @var User $admin */
        $admin = User::factory()->admin()->create();

        // Act

        /** @var TestResponse<JsonResponse> $response */
        $response = $this->actingAs($admin)->getJson('/api/play-event-imports?fields[play_event_imports]=user_id');

        // Assert

        $response->assertUnprocessable();
    }

    /**
     * Reject an empty source filter instead of listing every import.
     */
    #[Test]
    public function it_rejects_a_blank_source_filter(): void
    {
        // Arrange

        /** @var User $admin */
        $admin = User::factory()->admin()->create();

        // Act

        /** @var TestResponse<JsonResponse> $response */
        $response = $this->actingAs($admin)->getJson('/api/play-event-imports?filter[source]=');

        // Assert

        $response->assertUnprocessable();
    }
}
