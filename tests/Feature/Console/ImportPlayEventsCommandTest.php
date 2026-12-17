<?php

declare(strict_types=1);

namespace Tests\Feature\Console;

use App\Console\Commands\ImportPlayEventsCommand;
use App\Enums\PlayEventImportOutcome;
use App\Models\PlayEvent;
use App\Models\PlayEventImport;
use Database\Seeders\MemberSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\PendingCommand;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\BuildsPlayEventCsv;
use Tests\TestCase;

/**
 * Feature tests for the Play Event import command.
 */
#[CoversClass(ImportPlayEventsCommand::class)]
final class ImportPlayEventsCommandTest extends TestCase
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
     * Run the import command and narrow the pending command PHPUnit returns.
     *
     * `TestCase::artisan()` is typed as `PendingCommand|int` because a command
     * can be mocked to an exit code. These tests always receive the pending
     * command, and the assertion is what makes the later expectations type-safe.
     *
     * @param  string         $path the CSV path
     * @return PendingCommand the pending command
     */
    private function import(string $path): PendingCommand
    {
        $pending = $this->artisan('play-events:import', ['path' => $path]);
        $this->assertInstanceOf(PendingCommand::class, $pending);

        return $pending;
    }

    /*
    |--------------------------------------------------------------------------
    | Tests
    |--------------------------------------------------------------------------
    */

    /**
     * Print the sample counts and the row 6 sentence, then exit 0.
     */
    #[Test]
    public function it_imports_the_sample_file(): void
    {
        // Arrange

        $path = $this->writePlayEventCsv($this->sampleClubExport());

        // Act

        $this->import($path)
            ->expectsOutputToContain('Skipped Invalid: row 6, card. Card VC-999999 Is Not a Member')
            ->expectsOutputToContain('Skipped Duplicate: row 5, ARK-M12-004411')
            ->expectsOutputToContain('Created Count: 5')
            ->expectsOutputToContain('Skipped Duplicate Count: 1')
            ->expectsOutputToContain('Skipped Invalid Count: 2')
            ->assertSuccessful();

        // Assert

        $this->assertSame(5, PlayEvent::query()->count());
    }

    /**
     * A second run creates nothing and still exits 0.
     */
    #[Test]
    public function it_creates_nothing_on_a_second_run(): void
    {
        // Arrange

        $path = $this->writePlayEventCsv($this->sampleClubExport());
        $this->import($path)->assertSuccessful();

        // Act

        $this->import($path)
            ->expectsOutputToContain('Created Count: 0')
            ->assertSuccessful();

        // Assert

        $this->assertSame(5, PlayEvent::query()->count());
        $this->assertSame(2, PlayEventImport::query()->count());
    }

    /**
     * A missing path writes a failed row and exits 1.
     */
    #[Test]
    public function it_fails_when_the_path_is_missing(): void
    {
        // Act

        $this->import('/tmp/play-events-missing-'.bin2hex(random_bytes(4)).'.csv')
            ->expectsOutputToContain('Error: Import file was not found.')
            ->assertFailed();

        // Assert

        $this->assertSame(0, PlayEvent::query()->count());
        $this->assertSame(1, PlayEventImport::query()->where('outcome', PlayEventImportOutcome::Failed)->count());
    }

    /**
     * A header-only file writes a failed row and exits 1.
     */
    #[Test]
    public function it_fails_when_the_file_has_no_data_rows(): void
    {
        // Arrange

        $path = $this->writePlayEventCsv("club,machine,bet_id,card,played_at,stake_eur,status\n");

        // Act

        $this->import($path)
            ->expectsOutputToContain('Error: The file contains no data rows.')
            ->assertFailed();

        // Assert

        $this->assertSame(0, PlayEvent::query()->count());
        $this->assertDatabaseHas('play_event_imports', [
            'outcome' => PlayEventImportOutcome::Failed->value,
            'message' => 'The File Contains No Data Rows',
        ]);
    }

    /**
     * An unknown column writes a failed row and exits 1.
     */
    #[Test]
    public function it_fails_when_the_header_has_an_unknown_column(): void
    {
        // Arrange

        $csv = <<<'CSV'
club,machine,bet_id,card,played_at,stake_eur,status,notes
ARK,M07,ARK-M07-000981,VC-100231,2026-12-08T19:02:11,20.00,ok,hello
CSV;
        $path = $this->writePlayEventCsv($csv);

        // Act

        $this->import($path)
            ->expectsOutputToContain('Error: Unknown column notes.')
            ->assertFailed();

        // Assert

        $this->assertSame(0, PlayEvent::query()->count());
        $this->assertSame(1, PlayEventImport::query()->where('outcome', PlayEventImportOutcome::Failed)->count());
    }
}
