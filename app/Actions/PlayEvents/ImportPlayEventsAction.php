<?php

declare(strict_types=1);

namespace App\Actions\PlayEvents;

use App\DataTransferObjects\PlayEvents\ImportPlayEventLine;
use App\DataTransferObjects\PlayEvents\ImportPlayEventsContext;
use App\DataTransferObjects\PlayEvents\ImportPlayEventsResult;
use App\Enums\PlayEventImportOutcome;
use App\Enums\PlayEventLineOutcome;
use App\Exceptions\DuplicatePlayEventException;
use App\Exceptions\InvalidPlayEventImportException;
use App\Models\PlayEventImport;
use App\Rules\PlayEventRuleSet;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Imports a club export by calling `CreatePlayEventAction` once per valid row.
 *
 * The command and the upload both call this Action. Parsing stays here. A
 * missing file, a bad header, or a file with no data rows writes a `failed`
 * audit row and throws before any Play Event is inserted. A bad cell skips
 * that row and later rows still run. The audit insert after a processed file
 * is not wrapped in a catch: if it throws, the plays stay and the exception
 * propagates as a normal database failure.
 */
final class ImportPlayEventsAction
{
    /*
    |--------------------------------------------------------------------------
    | Constants
    |--------------------------------------------------------------------------
    */

    /**
     * How many cell errors are returned with the result.
     *
     * The counts still include every skip. A hostile file cannot fill the
     * response with one message per cell past this cap.
     *
     * @var int
     */
    private const MAX_REPORTED_ERRORS = 50;

    /**
     * How many data rows one file may contain.
     *
     * A 1 MB file can hold tens of thousands of minimal rows. Each row is its
     * own transaction, so an unbounded file would hold the request open. The
     * sample export is eight rows. A thousand is enough for a club day and
     * still fails before any insert.
     *
     * @var int
     */
    private const MAX_DATA_ROWS = 1000;

    /**
     * How many outcome lines are returned with the result.
     *
     * Created and duplicate rows are included. The counts still cover every
     * row. Past this cap the result says the list was cut.
     *
     * @var int
     */
    private const MAX_REPORTED_LINES = 50;

    /*
    |--------------------------------------------------------------------------
    | Constructor
    |--------------------------------------------------------------------------
    */

    /**
     * Create a new ImportPlayEventsAction.
     *
     * @param CreatePlayEventAction $createPlayEvent the single-bet write
     */
    public function __construct(
        private readonly CreatePlayEventAction $createPlayEvent,
    ) {}

    /*
    |--------------------------------------------------------------------------
    | Public
    |--------------------------------------------------------------------------
    */

    /**
     * Import the CSV at `$path`.
     *
     * @param  string                  $path    a filesystem path, never a client-supplied path on upload
     * @param  ImportPlayEventsContext $context who ran it and the basename label
     * @return ImportPlayEventsResult  the audit row and the per-row report
     *
     * @throws InvalidPlayEventImportException when the file cannot be processed
     */
    public function execute(string $path, ImportPlayEventsContext $context): ImportPlayEventsResult
    {
        if (! is_file($path) || ! is_readable($path)) {
            $this->failImport($context, InvalidPlayEventImportException::notFound());
        }

        $handle = fopen($path, 'rb');

        if ($handle === false) {
            $this->failImport($context, InvalidPlayEventImportException::notFound());
        }

        try {
            return $this->importHandle($handle, $path, $context);
        } finally {
            fclose($handle);
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Private
    |--------------------------------------------------------------------------
    */

    /**
     * Parse an open handle and write the plays.
     *
     * Rows are buffered after the header check so an empty file fails before
     * any insert. The upload is capped at 1024 KB, which bounds that buffer
     * for the untrusted caller. The command reads a staff file of the same shape.
     *
     * @param  resource                $handle  the open CSV
     * @param  string                  $path    the path, used only to tell an empty file from an unreadable one
     * @param  ImportPlayEventsContext $context the audit context
     * @return ImportPlayEventsResult  the processed-file result
     *
     * @throws InvalidPlayEventImportException when the header or the body cannot be used
     */
    private function importHandle(mixed $handle, string $path, ImportPlayEventsContext $context): ImportPlayEventsResult
    {
        if (! is_resource($handle)) {
            $this->failImport($context, InvalidPlayEventImportException::unreadable());
        }

        $header = fgetcsv($handle, null, ',', '"', '');

        if ($header === false) {
            $size = filesize($path);
            $exception = is_int($size) && $size > 0
                ? InvalidPlayEventImportException::unreadable()
                : InvalidPlayEventImportException::noDataRows();

            $this->failImport($context, $exception);
        }

        $titles = $this->titles($header);

        if ($titles === null) {
            $this->failImport($context, InvalidPlayEventImportException::unreadable());
        }

        $this->assertHeader($titles, $context);

        /** @var list<list<string|null>> $dataRows */
        $dataRows = [];

        while (($row = fgetcsv($handle, null, ',', '"', '')) !== false) {
            if ($row === [null] || $row === ['']) {
                continue;
            }

            /** @var list<string|null> $cells */
            $cells = [];

            foreach ($row as $cell) {
                $cells[] = is_string($cell) ? $cell : null;
            }

            $dataRows[] = $cells;
        }

        if ($dataRows === []) {
            $this->failImport($context, InvalidPlayEventImportException::noDataRows());
        }

        if (count($dataRows) > self::MAX_DATA_ROWS) {
            $this->failImport($context, InvalidPlayEventImportException::tooManyRows(self::MAX_DATA_ROWS));
        }

        return $this->importRows($dataRows, $titles, $context);
    }

    /**
     * Reject a header that is not exactly the closed allow-list.
     *
     * Duplicate titles are reported before unknown ones, and unknown titles
     * before missing ones, so a misspelled column is not also described as absent.
     *
     * @param  list<string>            $titles  the trimmed header titles
     * @param  ImportPlayEventsContext $context the audit context
     * @return void
     *
     * @throws InvalidPlayEventImportException when the header is not usable
     */
    private function assertHeader(array $titles, ImportPlayEventsContext $context): void
    {
        /** @var array<string, true> $seen */
        $seen = [];

        foreach ($titles as $title) {
            if (isset($seen[$title])) {
                $this->failImport($context, InvalidPlayEventImportException::duplicateColumn($title));
            }

            $seen[$title] = true;
        }

        foreach ($titles as $title) {
            if (! in_array($title, PlayEventRuleSet::COLUMNS, true)) {
                $this->failImport(
                    $context,
                    InvalidPlayEventImportException::unknownColumn($title, PlayEventRuleSet::expectedColumns()),
                );
            }
        }

        foreach (PlayEventRuleSet::COLUMNS as $column) {
            if (! in_array($column, $titles, true)) {
                $this->failImport($context, InvalidPlayEventImportException::missingColumn($column));
            }
        }
    }

    /**
     * Write each data row and then the `imported` audit row.
     *
     * @param  list<list<string|null>> $dataRows the data rows, blank lines already removed
     * @param  list<string>            $titles   the header titles
     * @param  ImportPlayEventsContext $context  the audit context
     * @return ImportPlayEventsResult  the processed-file result
     */
    private function importRows(array $dataRows, array $titles, ImportPlayEventsContext $context): ImportPlayEventsResult
    {
        /** @var list<ImportPlayEventLine> $lines */
        $lines = [];

        /** @var array<string, string> $errors */
        $errors = [];

        $created = 0;
        $duplicates = 0;
        $invalid = 0;
        $reportedErrors = 0;
        $truncated = false;
        $linesTruncated = false;
        $rowNumber = 0;

        $import = $this->openImport($context);

        foreach ($dataRows as $cells) {
            $rowNumber++;

            if (count($cells) !== count($titles)) {
                $invalid++;
                $this->recordInvalid(
                    row: $rowNumber,
                    column: '',
                    message: PlayEventRuleSet::rowWidth($rowNumber, count($cells)),
                    betId: '',
                    lines: $lines,
                    errors: $errors,
                    reportedErrors: $reportedErrors,
                    truncated: $truncated,
                    linesTruncated: $linesTruncated,
                );

                continue;
            }

            /** @var array<string, string> $payload */
            $payload = [];

            foreach ($titles as $index => $title) {
                $cell = $cells[$index] ?? '';
                $payload[$title] = trim($cell);
            }

            $validator = Validator::make(
                $payload,
                PlayEventRuleSet::rules(),
                PlayEventRuleSet::messages($payload),
            );

            if ($validator->fails()) {
                $invalid++;
                $betId = $payload['bet_id'] ?? '';

                foreach ($validator->errors()->messages() as $column => $columnMessages) {
                    $text = $columnMessages[0] ?? '';

                    if ($text === '') {
                        continue;
                    }

                    $this->recordInvalid(
                        row: $rowNumber,
                        column: $column,
                        message: $text,
                        betId: $this->shownBetId($betId),
                        lines: $lines,
                        errors: $errors,
                        reportedErrors: $reportedErrors,
                        truncated: $truncated,
                        linesTruncated: $linesTruncated,
                    );
                }

                continue;
            }

            /** @var array<string, mixed> $validated */
            $validated = $validator->validated();

            try {
                $playEvent = $this->createPlayEvent->execute(
                    PlayEventRuleSet::toData($validated),
                    $context->userId,
                    $import->id,
                );
                $created++;
                $this->recordLine(
                    new ImportPlayEventLine(
                        row: $rowNumber,
                        betId: $playEvent->bet_id,
                        outcome: PlayEventLineOutcome::Created,
                        column: '',
                        message: '',
                    ),
                    $lines,
                    $linesTruncated,
                );
            } catch (DuplicatePlayEventException) {
                $duplicates++;
                $this->recordLine(
                    new ImportPlayEventLine(
                        row: $rowNumber,
                        betId: $this->shownBetId(is_string($validated['bet_id'] ?? null) ? $validated['bet_id'] : ''),
                        outcome: PlayEventLineOutcome::SkippedDuplicate,
                        column: '',
                        message: '',
                    ),
                    $lines,
                    $linesTruncated,
                );
            } catch (ValidationException $exception) {
                /*
                 * The row passed this Action's validator, then the single-bet
                 * write rejected it. That is the card deleted between the two
                 * checks. It is the same skip as an unknown card. Aborting
                 * would leave the earlier rows committed and no audit row.
                 */
                $invalid++;
                $text = $this->firstCardMessage($exception);

                if ($text === null) {
                    $card = $validated['card'] ?? null;
                    $text = PlayEventRuleSet::cardIsNotAMember(is_string($card) ? $card : '');
                }

                $this->recordInvalid(
                    row: $rowNumber,
                    column: 'card',
                    message: $text,
                    betId: $this->shownBetId(is_string($validated['bet_id'] ?? null) ? $validated['bet_id'] : ''),
                    lines: $lines,
                    errors: $errors,
                    reportedErrors: $reportedErrors,
                    truncated: $truncated,
                    linesTruncated: $linesTruncated,
                );
            }
        }

        $import->fill([
            'created_count' => $created,
            'skipped_duplicate_count' => $duplicates,
            'skipped_invalid_count' => $invalid,
        ])->save();

        return new ImportPlayEventsResult(
            import: $import,
            lines: $lines,
            errors: $errors,
            errorsTruncated: $truncated,
            linesTruncated: $linesTruncated,
        );
    }

    /**
     * Open the audit row before any bet is inserted.
     *
     * The bet's `play_event_import_id` is written on the same insert as the
     * points. The row has to exist first. Counts are filled in after the loop.
     * A failure of that later update leaves the bets attached to this row.
     *
     * @param  ImportPlayEventsContext $context who ran the import
     * @return PlayEventImport         the open audit row
     */
    private function openImport(ImportPlayEventsContext $context): PlayEventImport
    {
        return PlayEventImport::query()->create([
            'user_id' => $context->userId,
            'source' => $context->source,
            'original_filename' => $context->originalFilename,
            'outcome' => PlayEventImportOutcome::Imported,
            'created_count' => 0,
            'skipped_duplicate_count' => 0,
            'skipped_invalid_count' => 0,
            'message' => null,
        ]);
    }

    /**
     * A bet ID safe to echo in `meta.lines` and the command output.
     *
     * Control characters are removed, then the value is cut at 64 characters,
     * the same cap as a stored `bet_id`. A quoted cell can be much longer.
     *
     * @param  string $betId the raw cell
     * @return string the value placed on the line
     */
    private function shownBetId(string $betId): string
    {
        $clean = preg_replace('/[\x00-\x1F\x7F]/', '', $betId) ?? '';

        if (mb_strlen($clean) <= 64) {
            return $clean;
        }

        return mb_substr($clean, 0, 64);
    }

    /**
     * Keep one invalid line, and stop adding them after the cap.
     *
     * @param list<ImportPlayEventLine> $lines
     * @param array<string, string>     $errors
     */
    private function recordInvalid(
        int $row,
        string $column,
        string $message,
        string $betId,
        array &$lines,
        array &$errors,
        int &$reportedErrors,
        bool &$truncated,
        bool &$linesTruncated,
    ): void {
        $reportedErrors++;

        if ($reportedErrors > self::MAX_REPORTED_ERRORS) {
            $truncated = true;

            return;
        }

        $key = $column === '' ? 'rows.'.$row : 'rows.'.$row.'.'.$column;
        $errors[$key] = $message;
        $this->recordLine(
            new ImportPlayEventLine(
                row: $row,
                betId: $betId,
                outcome: PlayEventLineOutcome::SkippedInvalid,
                column: $column,
                message: $message,
            ),
            $lines,
            $linesTruncated,
        );
    }

    /**
     * Keep one outcome line, and stop adding them after the cap.
     *
     * @param list<ImportPlayEventLine> $lines
     */
    private function recordLine(ImportPlayEventLine $line, array &$lines, bool &$linesTruncated): void
    {
        if (count($lines) >= self::MAX_REPORTED_LINES) {
            $linesTruncated = true;

            return;
        }

        $lines[] = $line;
    }

    /**
     * The first card message on a validation exception, when it is a string.
     *
     * `errors()` is a bag of lists. The card key is the one this catch records,
     * because the race it covers is a Member deleted after the row was accepted.
     *
     * @param  ValidationException $exception the refusal from the single-bet write
     * @return string|null         the first card sentence, or null when the bag has none
     */
    private function firstCardMessage(ValidationException $exception): ?string
    {
        $messages = $exception->errors()['card'] ?? null;

        if (! is_array($messages)) {
            return null;
        }

        $first = $messages[0] ?? null;

        return is_string($first) ? $first : null;
    }

    /**
     * Write the `failed` audit row and throw.
     *
     * The insert is not caught. A database failure here is the same failure as
     * any other, and no Play Event has been inserted yet.
     *
     * @param  ImportPlayEventsContext         $context   the audit context
     * @param  InvalidPlayEventImportException $exception the file-level failure
     * @return never
     *
     * @throws InvalidPlayEventImportException always
     */
    private function failImport(ImportPlayEventsContext $context, InvalidPlayEventImportException $exception): never
    {
        PlayEventImport::query()->create([
            'user_id' => $context->userId,
            'source' => $context->source,
            'original_filename' => $context->originalFilename,
            'outcome' => PlayEventImportOutcome::Failed,
            'created_count' => 0,
            'skipped_duplicate_count' => 0,
            'skipped_invalid_count' => 0,
            'message' => $exception->getMessage(),
        ]);

        throw $exception;
    }

    /**
     * Trim a header row into titles, or null when it is not a CSV header.
     *
     * A leading UTF-8 BOM is stripped from the first title. Excel writes one,
     * and leaving it on `club` would fail the closed allow-list for an otherwise
     * valid sample file.
     *
     * @param  array<int, string|null>|false $header the `fgetcsv` header
     * @return list<string>|null             the titles, or null when the row cannot be used
     */
    private function titles(array|false $header): ?array
    {
        if ($header === false || $header === [] || $header === [null]) {
            return null;
        }

        /** @var list<string> $titles */
        $titles = [];

        foreach ($header as $index => $cell) {
            if (! is_string($cell)) {
                return null;
            }

            $title = trim($cell);

            if ($index === 0) {
                $title = preg_replace('/^\xEF\xBB\xBF/', '', $title) ?? $title;
            }

            if ($title === '') {
                return null;
            }

            $titles[] = $title;
        }

        return $titles;
    }
}
