<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/**
 * Thrown when an import file cannot be processed as a club export.
 *
 * The HTTP renderer uses the Title Case message. The command prints
 * `commandReason()`, which is sentence case after `Error:`. A failed audit
 * row is written before this is thrown, and no Play Event is inserted.
 */
final class InvalidPlayEventImportException extends RuntimeException
{
    /*
    |--------------------------------------------------------------------------
    | Constructor
    |--------------------------------------------------------------------------
    */

    /**
     * Create a new InvalidPlayEventImportException.
     *
     * @param string $message           the Title Case message, with no trailing period
     * @param string $commandReasonText the sentence-case reason the command prints
     */
    private function __construct(
        string $message,
        private readonly string $commandReasonText,
    ) {
        parent::__construct($message);
    }

    /*
    |--------------------------------------------------------------------------
    | Public
    |--------------------------------------------------------------------------
    */

    /**
     * The path does not exist or cannot be read.
     *
     * The failure table groups those two causes: the operator points the command
     * at a readable file. The upload never reaches here for a missing field,
     * because that is a FormRequest rejection and writes no audit row.
     *
     * @return self the missing-file failure
     */
    public static function notFound(): self
    {
        return new self(
            'Import File Was Not Found',
            'Import file was not found.',
        );
    }

    /**
     * `fgetcsv` could not read a header row from a non-empty file.
     *
     * @return self the unreadable-CSV failure
     */
    public static function unreadable(): self
    {
        return new self(
            'The File Could Not Be Read as CSV',
            'The file could not be read as CSV.',
        );
    }

    /**
     * The header is usable but the file has no data rows.
     *
     * Distinct from a missing upload, which never reaches the Action.
     *
     * @return self the empty-file failure
     */
    public static function noDataRows(): self
    {
        return new self(
            'The File Contains No Data Rows',
            'The file contains no data rows.',
        );
    }

    /**
     * The file has more data rows than one request may write.
     *
     * No Play Event is inserted. The cap is the bound that the 1024 KB size
     * limit does not provide, because a tiny row still costs a transaction.
     *
     * @param  int  $max the maximum data rows
     * @return self the too-many-rows failure
     */
    public static function tooManyRows(int $max): self
    {
        return new self(
            'The File Has More Than '.$max.' Data Rows',
            'The file has more than '.$max.' data rows.',
        );
    }

    /**
     * A required header title is absent.
     *
     * @param  string $name the missing column title
     * @return self   the missing-column failure
     */
    public static function missingColumn(string $name): self
    {
        return new self(
            'Required Column '.$name.' Is Missing',
            'Required column '.$name.' is missing.',
        );
    }

    /**
     * The header names a title outside the closed allow-list.
     *
     * @param  string $name     the unknown title
     * @param  string $expected the comma-separated allow-list
     * @return self   the unknown-column failure
     */
    public static function unknownColumn(string $name, string $expected): self
    {
        return new self(
            'Unknown Column '.self::shownTitle($name).'. Expected '.$expected,
            'Unknown column '.self::shownTitle($name).'. Expected '.$expected.'.',
        );
    }

    /**
     * The header repeats a title.
     *
     * @param  string $name the duplicated title
     * @return self   the duplicate-column failure
     */
    public static function duplicateColumn(string $name): self
    {
        return new self(
            'Duplicate Column '.self::shownTitle($name),
            'Duplicate column '.self::shownTitle($name).'.',
        );
    }

    /**
     * Sentence-case reason for the command's `Error:` line.
     *
     * @return string the reason, including its trailing period
     */
    public function commandReason(): string
    {
        return $this->commandReasonText;
    }

    /**
     * A header title safe to store in the 255-character audit message.
     *
     * Control characters are removed, then the title is cut at 64 characters.
     * The expected-column list is appended after that, so a long title cannot
     * overflow `play_event_imports.message`.
     *
     * @param  string $name the raw header title
     * @return string the title used in the sentence
     */
    private static function shownTitle(string $name): string
    {
        $clean = preg_replace('/[\x00-\x1F\x7F]/', '', $name) ?? '';

        if ($clean === '') {
            return 'Unreadable';
        }

        if (mb_strlen($clean) <= 64) {
            return $clean;
        }

        return mb_substr($clean, 0, 64);
    }
}
