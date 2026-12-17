<?php

declare(strict_types=1);

namespace App\Rules;

use App\DataTransferObjects\PlayEvents\CreatePlayEventData;

/**
 * Shared rules and catalogue messages for one Play Event.
 *
 * `StorePlayEventRequest` and `ImportPlayEventsAction` both use this class so
 * a row the single-bet endpoint rejects is the same row an import skips.
 * Laravel's default "field must be" copy is not used.
 */
final class PlayEventRuleSet
{
    /*
    |--------------------------------------------------------------------------
    | Constants
    |--------------------------------------------------------------------------
    */

    /**
     * Closed header allow-list, in canonical order.
     *
     * Order in the file may vary. An unknown or duplicate title fails the file
     * before any insert. Extra columns are not ignored.
     *
     * @var list<string>
     */
    public const COLUMNS = [
        'club',
        'machine',
        'bet_id',
        'card',
        'played_at',
        'stake_eur',
        'status',
    ];

    /**
     * How many header columns a data row must have.
     *
     * The width message names this number. A short or long row is one error
     * and its cells are not also validated.
     *
     * @var int
     */
    public const HEADER_WIDTH = 7;

    /**
     * Cells longer than this are left out of the sentence.
     *
     * One cell must not be able to fill the response.
     *
     * @var int
     */
    public const MAX_VALUE_LENGTH = 64;

    /**
     * Control characters, including a newline inside a quoted cell.
     *
     * A quoted CSV field can contain a line break. Echoing that break into
     * `meta.lines` or the command output would split one row across lines.
     *
     * @var string
     */
    public const CONTROL_CHARACTERS = '/[\x00-\x1F\x7F]/';

    /**
     * Display labels for the catalogue.
     *
     * `stake_eur` reads as Stake, matching the stake sentences. `bet_id` keeps
     * `ID` in Title Case.
     *
     * @var array<string, string>
     */
    private const LABELS = [
        'club' => 'Club',
        'machine' => 'Machine',
        'bet_id' => 'Bet ID',
        'card' => 'Card',
        'played_at' => 'Played At',
        'stake_eur' => 'Stake',
        'status' => 'Status',
    ];

    /**
     * Maximum lengths for the string columns that have one.
     *
     * @var array<string, int>
     */
    private const MAX_LENGTHS = [
        'club' => 16,
        'machine' => 16,
        'bet_id' => 64,
        'card' => 32,
    ];

    /*
    |--------------------------------------------------------------------------
    | Public
    |--------------------------------------------------------------------------
    */

    /**
     * Validation rules for one bet.
     *
     * There is no `unique` rule. The `(club, bet_id)` index is the replay guard,
     * because a validation lookup would race a concurrent insert.
     *
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        return [
            'club' => ['required', 'string', 'max:16', 'not_regex:'.self::CONTROL_CHARACTERS],
            'machine' => ['required', 'string', 'max:16', 'not_regex:'.self::CONTROL_CHARACTERS],
            'bet_id' => ['required', 'string', 'max:64', 'not_regex:'.self::CONTROL_CHARACTERS],
            'card' => ['required', 'string', 'max:32', 'not_regex:'.self::CONTROL_CHARACTERS, 'exists:members,card'],
            'played_at' => ['required', 'string', 'date_format:Y-m-d\TH:i:s', 'not_regex:'.self::CONTROL_CHARACTERS],
            'stake_eur' => ['required', 'decimal:0,2', 'min:0.01', 'max:99999999.99', 'not_regex:'.self::CONTROL_CHARACTERS],
            'status' => ['required', 'string', 'in:ok', 'not_regex:'.self::CONTROL_CHARACTERS],
        ];
    }

    /**
     * Catalogue messages for a payload, with the cell values already applied.
     *
     * Built from the request or the CSV row so a value longer than 64 characters
     * is omitted here, rather than interpolated afterwards by Laravel.
     *
     * @param  array<string, string> $cells column to raw cell
     * @return array<string, string> Laravel message keys to catalogue sentences
     */
    public static function messages(array $cells): array
    {
        $messages = [];

        foreach (self::COLUMNS as $column) {
            $value = $cells[$column] ?? '';
            $messages[$column.'.required'] = self::required($column);
            $messages[$column.'.string'] = self::required($column);
            $messages[$column.'.max'] = self::tooLong($column);
            $messages[$column.'.not_regex'] = self::controlCharacter($column);
        }

        $messages['card.exists'] = self::cardIsNotAMember($cells['card'] ?? '');
        $messages['played_at.date_format'] = self::playedAt($cells['played_at'] ?? '');
        $messages['stake_eur.decimal'] = self::stakeDecimals($cells['stake_eur'] ?? '');
        $messages['stake_eur.min'] = self::stakeMinimum($cells['stake_eur'] ?? '');
        $messages['stake_eur.max'] = self::stakeMaximum($cells['stake_eur'] ?? '');
        $messages['status.in'] = self::status($cells['status'] ?? '');

        return $messages;
    }

    /**
     * Build a DTO from a validated payload.
     *
     * @param  array<string, mixed> $payload the validator's validated data
     * @return CreatePlayEventData  the typed bet
     */
    public static function toData(array $payload): CreatePlayEventData
    {
        return new CreatePlayEventData(
            club: self::stringValue($payload, 'club'),
            machine: self::stringValue($payload, 'machine'),
            betId: self::stringValue($payload, 'bet_id'),
            card: self::stringValue($payload, 'card'),
            playedAt: self::stringValue($payload, 'played_at'),
            stakeEur: self::stringValue($payload, 'stake_eur'),
            status: self::stringValue($payload, 'status'),
        );
    }

    /**
     * A data row whose width does not match the header.
     *
     * @param  int    $row   the 1-based data row
     * @param  int    $count how many values the row had
     * @return string the catalogue sentence
     */
    public static function rowWidth(int $row, int $count): string
    {
        return 'Row '.$row.' Has '.$count.' Values and the Header Has '.self::HEADER_WIDTH;
    }

    /**
     * The comma-separated header allow-list, for an unknown-column message.
     *
     * @return string the expected titles
     */
    public static function expectedColumns(): string
    {
        return implode(', ', self::COLUMNS);
    }

    /**
     * Blank required column.
     *
     * @param  string $column the CSV column
     * @return string the catalogue sentence
     */
    public static function required(string $column): string
    {
        return self::label($column).' Is Required';
    }

    /**
     * Card that is not a seeded Member.
     *
     * @param  string $value the cell
     * @return string the catalogue sentence
     */
    public static function cardIsNotAMember(string $value): string
    {
        $shown = self::shown($value);

        return $shown === null
            ? 'Card Is Not a Member'
            : 'Card '.$shown.' Is Not a Member';
    }

    /*
    |--------------------------------------------------------------------------
    | Private
    |--------------------------------------------------------------------------
    */

    /**
     * Stake that is not a decimal with at most two places.
     *
     * @param  string $value the cell
     * @return string the catalogue sentence
     */
    private static function stakeDecimals(string $value): string
    {
        $shown = self::shown($value);

        return $shown === null
            ? 'Stake Must Have at Most 2 Decimal Places'
            : 'Stake '.$shown.' Must Have at Most 2 Decimal Places';
    }

    /**
     * Stake below `0.01`.
     *
     * @param  string $value the cell
     * @return string the catalogue sentence
     */
    private static function stakeMinimum(string $value): string
    {
        $shown = self::shown($value);

        return $shown === null
            ? 'Stake Must Be at Least 0.01'
            : 'Stake '.$shown.' Must Be at Least 0.01';
    }

    /**
     * Stake above `99999999.99`.
     *
     * @param  string $value the cell
     * @return string the catalogue sentence
     */
    private static function stakeMaximum(string $value): string
    {
        $shown = self::shown($value);

        return $shown === null
            ? 'Stake Must Be at Most 99999999.99'
            : 'Stake '.$shown.' Must Be at Most 99999999.99';
    }

    /**
     * Play time that is not `Y-m-d\TH:i:s`.
     *
     * @param  string $value the cell
     * @return string the catalogue sentence
     */
    private static function playedAt(string $value): string
    {
        $shown = self::shown($value);

        return $shown === null
            ? 'Played At Must Use 2026-12-08T19:02:11'
            : 'Played At '.$shown.' Must Use 2026-12-08T19:02:11';
    }

    /**
     * Status other than `ok`.
     *
     * @param  string $value the cell
     * @return string the catalogue sentence
     */
    private static function status(string $value): string
    {
        $shown = self::shown($value);

        return $shown === null
            ? 'Status Is Not Allowed. The Only Status Is ok'
            : 'Status '.$shown.' Is Not Allowed. The Only Status Is ok';
    }

    /**
     * A cell that contains a control character.
     *
     * The value itself is not repeated. A newline in the sentence would break
     * the command output and the JSON line.
     *
     * @param  string $column the CSV column
     * @return string the catalogue sentence
     */
    private static function controlCharacter(string $column): string
    {
        return self::label($column).' Contains a Control Character';
    }

    /**
     * Column longer than its maximum.
     *
     * @param  string $column the CSV column
     * @return string the catalogue sentence
     */
    private static function tooLong(string $column): string
    {
        $max = self::MAX_LENGTHS[$column] ?? 0;

        return self::label($column).' Is Longer Than '.$max.' Characters';
    }

    /**
     * Title Case label for a column.
     *
     * @param  string $column the CSV column
     * @return string the label used in a sentence
     */
    private static function label(string $column): string
    {
        return self::LABELS[$column] ?? $column;
    }

    /**
     * The cell text to include, or null when it must be omitted.
     *
     * Empty cells and cells longer than 64 characters are omitted so the
     * sentence still names the column without echoing a blank or a huge value.
     *
     * @param  string      $value the cell
     * @return string|null the text to insert, or null to leave it out
     */
    private static function shown(string $value): ?string
    {
        if ($value === '' || mb_strlen($value) > self::MAX_VALUE_LENGTH) {
            return null;
        }

        return $value;
    }

    /**
     * Read a validated string, or an empty string when the key is absent.
     *
     * The rules require every key. The empty fallback keeps the DTO constructor
     * typed if a caller passes a partial array.
     *
     * @param  array<string, mixed> $payload the validated payload
     * @param  string               $key     the column
     * @return string               the string value
     */
    private static function stringValue(array $payload, string $key): string
    {
        $value = $payload[$key] ?? '';

        return is_string($value) ? $value : '';
    }
}
