<?php

declare(strict_types=1);

namespace App\DataTransferObjects\PlayEvents;

use App\Enums\PlayEventLineOutcome;

/**
 * One data row's outcome from a processed import.
 *
 * `column` and `message` are empty strings when the row was created or skipped
 * as a duplicate, so every line in `meta.lines` has the same keys and types.
 */
final readonly class ImportPlayEventLine
{
    /*
    |--------------------------------------------------------------------------
    | Constructor
    |--------------------------------------------------------------------------
    */

    /**
     * Create a new ImportPlayEventLine.
     *
     * @param int                  $row     the 1-based data row, the header is not row 1
     * @param string               $betId   the bet ID when the row had one, otherwise empty
     * @param PlayEventLineOutcome $outcome created, skipped duplicate, or skipped invalid
     * @param string               $column  the failing column, or empty when the row has none
     * @param string               $message the catalogue sentence, or empty when the row did not fail
     */
    public function __construct(
        public int $row,
        public string $betId,
        public PlayEventLineOutcome $outcome,
        public string $column,
        public string $message,
    ) {}

    /*
    |--------------------------------------------------------------------------
    | Public
    |--------------------------------------------------------------------------
    */

    /**
     * The line as the upload's `meta.lines` entry.
     *
     * @return array{row: int, bet_id: string, outcome: string, column: string, message: string}
     */
    public function toMeta(): array
    {
        return [
            'row' => $this->row,
            'bet_id' => $this->betId,
            'outcome' => $this->outcome->value,
            'column' => $this->column,
            'message' => $this->message,
        ];
    }

    /**
     * The line as the command prints it.
     *
     * @return string one stdout line, without a trailing newline
     */
    public function commandText(): string
    {
        return match ($this->outcome) {
            PlayEventLineOutcome::Created => 'Created: '.$this->betId,
            PlayEventLineOutcome::SkippedDuplicate => 'Skipped Duplicate: row '.$this->row.', '.$this->betId,
            PlayEventLineOutcome::SkippedInvalid => $this->column === ''
                ? 'Skipped Invalid: row '.$this->row.'. '.$this->message
                : 'Skipped Invalid: row '.$this->row.', '.$this->column.'. '.$this->message,
        };
    }
}
