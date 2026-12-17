<?php

declare(strict_types=1);

namespace Tests\Feature\Actions\PlayEvents;

use App\Actions\PlayEvents\CreatePlayEventAction;
use App\Actions\PlayEvents\ImportPlayEventsAction;
use App\DataTransferObjects\PlayEvents\ImportPlayEventsContext;
use App\Enums\PlayEventImportOutcome;
use App\Enums\PlayEventLineOutcome;
use App\Exceptions\InvalidPlayEventImportException;
use App\Models\Member;
use App\Models\PlayEvent;
use App\Models\PlayEventImport;
use Database\Seeders\MemberSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\BuildsPlayEventCsv;
use Tests\TestCase;

/**
 * Feature tests for the shared Play Event import.
 */
#[CoversClass(ImportPlayEventsAction::class)]
#[CoversClass(CreatePlayEventAction::class)]
#[CoversClass(ImportPlayEventsContext::class)]
final class ImportPlayEventsActionTest extends TestCase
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
     * Assert the sample balances of 30, 25, and 57.
     *
     * @return void
     */
    private function assertSampleBalances(): void
    {
        $balances = Member::query()
            ->withSum('playEvents as points_balance', 'points')
            ->get()
            ->mapWithKeys(function (Member $member): array {
                $balance = $member->getAttribute('points_balance');

                return [$member->card => is_numeric($balance) ? (int) $balance : 0];
            });

        $this->assertSame(30, $balances['VC-100231']);
        $this->assertSame(25, $balances['VC-100452']);
        $this->assertSame(57, $balances['VC-100877']);
    }

    /*
    |--------------------------------------------------------------------------
    | Tests
    |--------------------------------------------------------------------------
    */

    /**
     * Credit the sample file once: five created, one duplicate, two invalid.
     */
    #[Test]
    public function it_imports_the_sample_file(): void
    {
        // Arrange

        $path = $this->writePlayEventCsv($this->sampleClubExport(), 'club_export_2026-12-08.csv');

        // Act

        $result = app(ImportPlayEventsAction::class)->execute(
            $path,
            ImportPlayEventsContext::forCommand($path),
        );

        // Assert

        $this->assertSame(5, $result->import->created_count);
        $this->assertSame(1, $result->import->skipped_duplicate_count);
        $this->assertSame(2, $result->import->skipped_invalid_count);
        $this->assertSame('club_export_2026-12-08.csv', $result->import->original_filename);
        $this->assertNull($result->import->user_id);
        $this->assertSame(1, PlayEventImport::query()->count());
        $this->assertSame(5, PlayEvent::query()->count());
        $this->assertSame(
            5,
            PlayEvent::query()->where('play_event_import_id', $result->import->id)->count(),
        );

        $duplicate = collect($result->lines)->first(
            fn ($line): bool => $line->row === 5 && $line->outcome === PlayEventLineOutcome::SkippedDuplicate,
        );
        $this->assertNotNull($duplicate);
        $this->assertSame('ARK-M12-004411', $duplicate->betId);
        $this->assertSame('Card VC-999999 Is Not a Member', $result->errors['rows.6.card']);
        $this->assertSame('Card Is Required', $result->errors['rows.7.card']);
        $this->assertArrayNotHasKey('rows.5.bet_id', $result->errors);
        $this->assertSampleBalances();
    }

    /**
     * A second call creates no plays and writes a second audit row.
     */
    #[Test]
    public function it_creates_nothing_on_a_second_call(): void
    {
        // Arrange

        $path = $this->writePlayEventCsv($this->sampleClubExport());
        $action = app(ImportPlayEventsAction::class);
        $context = ImportPlayEventsContext::forCommand($path);
        $action->execute($path, $context);

        // Act

        $second = $action->execute($path, $context);

        // Assert

        $this->assertSame(0, $second->import->created_count);
        $this->assertSame(2, PlayEventImport::query()->count());
        $this->assertSame(5, PlayEvent::query()->count());
        $this->assertSampleBalances();
    }

    /**
     * An empty file writes a failed row and inserts no Play Events.
     */
    #[Test]
    public function it_records_a_failed_row_for_an_empty_file(): void
    {
        // Arrange

        $path = $this->writePlayEventCsv('');

        // Act

        try {
            app(ImportPlayEventsAction::class)->execute($path, ImportPlayEventsContext::forCommand($path));
            $this->fail('An empty file was imported.');
        } catch (InvalidPlayEventImportException $exception) {
            // Assert

            $this->assertSame('The File Contains No Data Rows', $exception->getMessage());
            $this->assertSame(0, PlayEvent::query()->count());
            $this->assertDatabaseHas('play_event_imports', [
                'outcome' => PlayEventImportOutcome::Failed->value,
                'message' => 'The File Contains No Data Rows',
            ]);
        }
    }

    /**
     * An unknown column writes a failed row and inserts no Play Events.
     */
    #[Test]
    public function it_records_a_failed_row_for_an_unknown_column(): void
    {
        // Arrange

        $csv = <<<'CSV'
club,machine,bet_id,card,played_at,stake_eur,status,notes
ARK,M07,ARK-M07-000981,VC-100231,2026-12-08T19:02:11,20.00,ok,hello
CSV;
        $path = $this->writePlayEventCsv($csv);

        // Act

        try {
            app(ImportPlayEventsAction::class)->execute($path, ImportPlayEventsContext::forCommand($path));
            $this->fail('An unknown column was imported.');
        } catch (InvalidPlayEventImportException $exception) {
            // Assert

            $this->assertStringContainsString('Unknown Column notes', $exception->getMessage());
            $this->assertSame(0, PlayEvent::query()->count());
            $this->assertSame(1, PlayEventImport::query()->where('outcome', PlayEventImportOutcome::Failed)->count());
        }
    }

    /**
     * Name a bad stake, a bad time, a bad status, and a short row.
     */
    #[Test]
    public function it_names_each_invalid_cell(): void
    {
        // Arrange

        $csv = <<<'CSV'
club,machine,bet_id,card,played_at,stake_eur,status
ARK,M07,ARK-M07-000981,VC-100231,2026-12-08T19:02:11,7.501,ok
ARK,M07,ARK-M07-000982,VC-100231,2026-12-08 19:02:11,10.00,ok
ARK,M07,ARK-M07-000983,VC-100231,2026-12-08T19:02:11,10.00,void
ARK,M07,ARK-M07-000984
CSV;
        $path = $this->writePlayEventCsv($csv);

        // Act

        $result = app(ImportPlayEventsAction::class)->execute($path, ImportPlayEventsContext::forCommand($path));

        // Assert

        $this->assertSame('Stake 7.501 Must Have at Most 2 Decimal Places', $result->errors['rows.1.stake_eur']);
        $this->assertSame(
            'Played At 2026-12-08 19:02:11 Must Use 2026-12-08T19:02:11',
            $result->errors['rows.2.played_at'],
        );
        $this->assertSame(
            'Status void Is Not Allowed. The Only Status Is ok',
            $result->errors['rows.3.status'],
        );
        $this->assertSame('Row 4 Has 3 Values and the Header Has 7', $result->errors['rows.4']);
        $this->assertSame(0, PlayEvent::query()->count());
    }

    /**
     * Cap reported cell errors at 50 and still count every skip.
     */
    #[Test]
    public function it_caps_reported_errors_at_fifty(): void
    {
        // Arrange

        $lines = ['club,machine,bet_id,card,played_at,stake_eur,status'];

        for ($row = 1; $row <= 51; $row++) {
            $lines[] = 'ARK,M07,ARK-M07-'.str_pad((string) $row, 6, '0', STR_PAD_LEFT).',,2026-12-08T19:02:11,1.00,ok';
        }

        $path = $this->writePlayEventCsv(implode("\n", $lines)."\n");

        // Act

        $result = app(ImportPlayEventsAction::class)->execute($path, ImportPlayEventsContext::forCommand($path));

        // Assert

        $this->assertTrue($result->errorsTruncated);
        $this->assertCount(50, $result->errors);
        $this->assertSame(51, $result->import->skipped_invalid_count);
        $this->assertSame(0, $result->import->created_count);
        $this->assertSame(0, PlayEvent::query()->count());
    }

    /**
     * A second file only adds the bet that was not in the first file.
     */
    #[Test]
    public function it_adds_only_the_new_bet_on_a_partial_rerun(): void
    {
        // Arrange

        $first = <<<'CSV'
club,machine,bet_id,card,played_at,stake_eur,status
ARK,M07,ARK-M07-000981,VC-100231,2026-12-08T19:02:11,20.00,ok
ARK,M03,ARK-M03-000120,VC-999999,2026-12-08T21:40:00,15.00,ok
CSV;
        $second = <<<'CSV'
club,machine,bet_id,card,played_at,stake_eur,status
ARK,M07,ARK-M07-000981,VC-100231,2026-12-08T19:02:11,20.00,ok
ARK,M07,ARK-M07-000983,VC-100452,2026-12-08T22:05:59,25.00,ok
CSV;
        $action = app(ImportPlayEventsAction::class);
        $firstPath = $this->writePlayEventCsv($first, 'first.csv');
        $action->execute($firstPath, ImportPlayEventsContext::forCommand($firstPath));

        // Act

        $secondPath = $this->writePlayEventCsv($second, 'second.csv');
        $result = $action->execute($secondPath, ImportPlayEventsContext::forCommand($secondPath));

        // Assert

        $this->assertSame(1, $result->import->created_count);
        $this->assertSame(1, $result->import->skipped_duplicate_count);
        $this->assertSame(2, PlayEvent::query()->count());
        $this->assertTrue(PlayEvent::query()->where('bet_id', 'ARK-M07-000983')->exists());
    }

    /**
     * A byte-order mark on the first title is still the closed header.
     */
    #[Test]
    public function it_accepts_a_byte_order_mark_on_the_header(): void
    {
        // Arrange

        $csv = "\xEF\xBB\xBF".$this->sampleClubExport();
        $path = $this->writePlayEventCsv($csv, 'bom.csv');

        // Act

        $result = app(ImportPlayEventsAction::class)->execute(
            $path,
            ImportPlayEventsContext::forCommand($path),
        );

        // Assert

        $this->assertSame(5, $result->import->created_count);
    }

    /**
     * A blank line is not a data row.
     */
    #[Test]
    public function it_skips_a_blank_line(): void
    {
        // Arrange

        $csv = "club,machine,bet_id,card,played_at,stake_eur,status\n\nARK,M07,ARK-M07-000981,VC-100231,2026-12-08T19:02:11,20.00,ok\n";
        $path = $this->writePlayEventCsv($csv, 'blank.csv');

        // Act

        $result = app(ImportPlayEventsAction::class)->execute(
            $path,
            ImportPlayEventsContext::forCommand($path),
        );

        // Assert

        $this->assertSame(1, $result->import->created_count);
        $this->assertSame(1, $result->lines[0]->row);
    }

    /**
     * A repeated header title fails the file and writes a failed row.
     */
    #[Test]
    public function it_rejects_a_duplicate_header(): void
    {
        // Arrange

        $csv = "club,club,bet_id,card,played_at,stake_eur,status\nARK,M07,ARK-M07-000981,VC-100231,2026-12-08T19:02:11,20.00,ok\n";
        $path = $this->writePlayEventCsv($csv, 'duplicate-header.csv');

        // Act

        try {
            app(ImportPlayEventsAction::class)->execute(
                $path,
                ImportPlayEventsContext::forCommand($path),
            );
            $this->fail('A duplicate header must throw.');
        } catch (InvalidPlayEventImportException $exception) {
            $this->assertSame('Duplicate Column club', $exception->getMessage());
        }

        // Assert

        $this->assertSame(0, PlayEvent::query()->count());
        $this->assertSame(1, PlayEventImport::query()->where('outcome', PlayEventImportOutcome::Failed)->count());
    }

    /**
     * A very long unknown title is stored in the audit message without a 500.
     */
    #[Test]
    public function it_caps_a_long_unknown_header_title(): void
    {
        // Arrange

        $title = str_repeat('a', 300);
        $csv = "club,machine,bet_id,card,played_at,stake_eur,status,{$title}\n";
        $path = $this->writePlayEventCsv($csv, 'long-header.csv');

        // Act

        try {
            app(ImportPlayEventsAction::class)->execute(
                $path,
                ImportPlayEventsContext::forCommand($path),
            );
            $this->fail('An unknown header must throw.');
        } catch (InvalidPlayEventImportException $exception) {
            $this->assertStringStartsWith('Unknown Column ', $exception->getMessage());
            $this->assertLessThanOrEqual(255, mb_strlen($exception->getMessage()));
        }

        // Assert

        $stored = PlayEventImport::query()->value('message');
        $this->assertIsString($stored);
        $this->assertLessThanOrEqual(255, mb_strlen($stored));
    }

    /**
     * A newline inside a quoted bet ID is a skipped row, not a broken line.
     */
    #[Test]
    public function it_rejects_a_control_character_in_a_cell(): void
    {
        // Arrange

        $csv = "club,machine,bet_id,card,played_at,stake_eur,status\nARK,M07,\"ARK\nM07\",VC-100231,2026-12-08T19:02:11,20.00,ok\n";
        $path = $this->writePlayEventCsv($csv, 'newline.csv');

        // Act

        $result = app(ImportPlayEventsAction::class)->execute(
            $path,
            ImportPlayEventsContext::forCommand($path),
        );

        // Assert

        $this->assertSame(0, $result->import->created_count);
        $this->assertSame('Bet ID Contains a Control Character', $result->errors['rows.1.bet_id'] ?? null);
        $this->assertStringNotContainsString("\n", $result->lines[0]->commandText());
    }
}
