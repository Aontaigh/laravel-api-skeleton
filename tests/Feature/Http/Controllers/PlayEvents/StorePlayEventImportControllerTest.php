<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\PlayEvents;

use App\Http\Controllers\PlayEventImports\StorePlayEventImportController;
use App\Http\Requests\PlayEventImports\StorePlayEventImportRequest;
use App\Http\Resources\PlayEventImportResource;
use App\Models\PlayEvent;
use App\Models\PlayEventImport;
use App\Models\User;
use App\Policies\PlayEventPolicy;
use Database\Seeders\MemberSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\BuildsPlayEventCsv;
use Tests\TestCase;

/**
 * Feature tests for the Play Event import upload.
 */
#[CoversClass(StorePlayEventImportController::class)]
#[CoversClass(StorePlayEventImportRequest::class)]
#[CoversClass(PlayEventImportResource::class)]
#[CoversClass(PlayEventPolicy::class)]
final class StorePlayEventImportControllerTest extends TestCase
{
    /*
    |--------------------------------------------------------------------------
    | Traits
    |--------------------------------------------------------------------------
    */

    use BuildsPlayEventCsv;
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
     * Post a CSV upload as the given User.
     *
     * @param  User                       $user     the caller
     * @param  string                     $contents the CSV text
     * @param  string                     $filename the client filename
     * @return TestResponse<JsonResponse> the response
     */
    private function upload(User $user, string $contents, string $filename = 'club.csv'): TestResponse
    {
        $file = UploadedFile::fake()->createWithContent($filename, $contents);

        return $this->actingAs($user)->post('/api/play-event-imports', [
            'file' => $file,
        ], ['Accept' => 'application/json']);
    }

    /*
    |--------------------------------------------------------------------------
    | Tests
    |--------------------------------------------------------------------------
    */

    /**
     * Import the sample file and report the two invalid cells.
     */
    #[Test]
    public function it_imports_the_sample_file(): void
    {
        // Arrange

        /** @var User $admin */
        $admin = User::factory()->admin()->create();

        // Act

        /** @var TestResponse<JsonResponse> $response */
        $response = $this->upload($admin, $this->sampleClubExport(), 'club.csv');

        // Assert

        $response->assertOk();
        $response->assertJsonPath('message', 'Play Events Imported Successfully');
        $response->assertJsonPath('data.created_count', 5);
        $response->assertJsonPath('data.skipped_duplicate_count', 1);
        $response->assertJsonPath('data.skipped_invalid_count', 2);
        $response->assertJsonPath('data.original_filename', 'club.csv');
        $errors = $response->json('meta.errors');
        $this->assertIsArray($errors);
        $this->assertSame('Card VC-999999 Is Not a Member', $errors['rows.6.card']);
        $this->assertSame('Card Is Required', $errors['rows.7.card']);
        $this->assertSame(1, PlayEventImport::query()->count());
        $this->assertDatabaseHas('play_event_imports', [
            'user_id' => $admin->id,
            'original_filename' => 'club.csv',
            'source' => 'upload',
        ]);
    }

    /**
     * A second upload creates nothing and writes a second audit row.
     */
    #[Test]
    public function it_creates_nothing_on_a_second_upload(): void
    {
        // Arrange

        /** @var User $admin */
        $admin = User::factory()->admin()->create();
        $this->upload($admin, $this->sampleClubExport())->assertOk();

        // Act

        /** @var TestResponse<JsonResponse> $response */
        $response = $this->upload($admin, $this->sampleClubExport());

        // Assert

        $response->assertOk();
        $response->assertJsonPath('data.created_count', 0);
        $this->assertSame(2, PlayEventImport::query()->count());
        $this->assertSame(5, PlayEvent::query()->count());
    }

    /**
     * A missing file is a validation failure and writes no audit row.
     */
    #[Test]
    public function it_rejects_a_missing_file_without_an_audit_row(): void
    {
        // Arrange

        /** @var User $admin */
        $admin = User::factory()->admin()->create();

        // Act

        /** @var TestResponse<JsonResponse> $response */
        $response = $this->actingAs($admin)->postJson('/api/play-event-imports', []);

        // Assert

        $response->assertUnprocessable();
        $response->assertJsonPath('message', 'Validation Failed');
        $this->assertSame(0, PlayEventImport::query()->count());
        $this->assertSame(0, PlayEvent::query()->count());
    }

    /**
     * A non-CSV extension is a validation failure and writes no audit row.
     */
    #[Test]
    public function it_rejects_a_pdf_without_an_audit_row(): void
    {
        // Arrange

        /** @var User $admin */
        $admin = User::factory()->admin()->create();
        $file = UploadedFile::fake()->create('notes.pdf', 1, 'application/pdf');

        // Act

        /** @var TestResponse<JsonResponse> $response */
        $response = $this->actingAs($admin)->post('/api/play-event-imports', [
            'file' => $file,
        ], ['Accept' => 'application/json']);

        // Assert

        $response->assertUnprocessable();
        $this->assertSame(0, PlayEventImport::query()->count());
    }

    /**
     * A file over 1024 KB is a validation failure and writes no audit row.
     */
    #[Test]
    public function it_rejects_an_oversize_file_without_an_audit_row(): void
    {
        // Arrange

        /** @var User $admin */
        $admin = User::factory()->admin()->create();
        $file = UploadedFile::fake()->create('club.csv', 1025);

        // Act

        /** @var TestResponse<JsonResponse> $response */
        $response = $this->actingAs($admin)->post('/api/play-event-imports', [
            'file' => $file,
        ], ['Accept' => 'application/json']);

        // Assert

        $response->assertUnprocessable();
        $this->assertSame(0, PlayEventImport::query()->count());
        $this->assertSame(0, PlayEvent::query()->count());
    }

    /**
     * An unknown column is 422, writes a failed row, and inserts no Play Events.
     */
    #[Test]
    public function it_records_a_failed_row_for_an_unknown_column(): void
    {
        // Arrange

        /** @var User $admin */
        $admin = User::factory()->admin()->create();
        $csv = <<<'CSV'
club,machine,bet_id,card,played_at,stake_eur,status,notes
ARK,M07,ARK-M07-000981,VC-100231,2026-12-08T19:02:11,20.00,ok,hello
CSV;

        // Act

        /** @var TestResponse<JsonResponse> $response */
        $response = $this->upload($admin, $csv);

        // Assert

        $response->assertUnprocessable();
        $response->assertJsonPath('message', 'Unknown Column notes. Expected club, machine, bet_id, card, played_at, stake_eur, status');
        $this->assertSame(0, PlayEvent::query()->count());
        $this->assertSame(1, PlayEventImport::query()->count());
    }

    /**
     * An empty file is 422, writes a failed row, and inserts no Play Events.
     */
    #[Test]
    public function it_records_a_failed_row_for_an_empty_file(): void
    {
        // Arrange

        /** @var User $admin */
        $admin = User::factory()->admin()->create();

        // Act

        /** @var TestResponse<JsonResponse> $response */
        $response = $this->upload($admin, '');

        // Assert

        $response->assertUnprocessable();
        $response->assertJsonPath('message', 'The File Contains No Data Rows');
        $this->assertSame(0, PlayEvent::query()->count());
        $this->assertSame(1, PlayEventImport::query()->count());
    }

    /**
     * The eleventh import in a minute is rate limited.
     */
    #[Test]
    public function it_rate_limits_the_eleventh_import(): void
    {
        // Arrange

        /** @var User $admin */
        $admin = User::factory()->admin()->create();
        $csv = <<<'CSV'
club,machine,bet_id,card,played_at,stake_eur,status
ARK,M07,ARK-M07-000981,VC-100231,2026-12-08T19:02:11,20.00,ok
CSV;

        // Act

        for ($attempt = 0; $attempt < 10; $attempt++) {
            $this->upload($admin, $csv)->assertOk();
        }

        /** @var TestResponse<JsonResponse> $response */
        $response = $this->upload($admin, $csv);

        // Assert

        $response->assertStatus(429);
        $response->assertJsonPath('message', 'Too Many Requests');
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
        $response = $this->postJson('/api/play-event-imports', []);

        // Assert

        $response->assertUnauthorized();
    }

    /*
     * Authorisation Tests
     * -------------------
     */

    /**
     * Deny Managers: they can list imports and cannot upload one.
     */
    #[Test]
    public function it_denies_managers(): void
    {
        // Arrange

        /** @var User $manager */
        $manager = User::factory()->manager()->create();

        // Act

        /** @var TestResponse<JsonResponse> $response */
        $response = $this->upload($manager, $this->sampleClubExport());

        // Assert

        $response->assertForbidden();
        $this->assertSame(0, PlayEventImport::query()->count());
    }
}
