<?php

declare(strict_types=1);

namespace App\Actions\PlayEvents;

use App\DataTransferObjects\PlayEvents\CreatePlayEventData;
use App\Exceptions\DuplicatePlayEventException;
use App\Models\Member;
use App\Models\PlayEvent;
use App\Rules\PlayEventRuleSet;
use App\Support\Points;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * Records one bet and its points on a single insert.
 *
 * The caller is not trusted to have checked the card or the stake. A missing
 * Member inside the transaction is a validation failure, which covers a card
 * deleted between the rule and the insert. The unique index is caught outside
 * the transaction, after it has rolled back. Any other database exception is
 * left alone so it stays a 500.
 */
final class CreatePlayEventAction
{
    /*
    |--------------------------------------------------------------------------
    | Public
    |--------------------------------------------------------------------------
    */

    /**
     * Persist one Play Event.
     *
     * @param  CreatePlayEventData $data              the bet to record
     * @param  int|null            $userId            the acting user, or null for the command
     * @param  int|null            $playEventImportId the import row, or null for a single post
     * @return PlayEvent           the created row
     *
     * @throws DuplicatePlayEventException when `(club, bet_id)` was already recorded
     * @throws ValidationException         when the card or the stake is not acceptable
     */
    public function execute(
        CreatePlayEventData $data,
        ?int $userId = null,
        ?int $playEventImportId = null,
    ): PlayEvent {
        $payload = $data->toPayload();
        $validator = validator($payload, PlayEventRuleSet::rules(), PlayEventRuleSet::messages($payload));

        if ($validator->fails()) {
            throw new ValidationException($validator);
        }

        /*
         * The unique violation is caught out here, not inside the closure.
         * `DB::transaction` rolls the statement back and rethrows, so the
         * losing insert is gone before this becomes a 409. Catching
         * `QueryException` would also swallow a dead connection and hide it
         * as a replay.
         */
        try {
            return DB::transaction(function () use ($data, $userId, $playEventImportId): PlayEvent {
                $member = Member::query()->where('card', $data->card)->first();

                if ($member === null) {
                    throw ValidationException::withMessages([
                        'card' => [PlayEventRuleSet::cardIsNotAMember($data->card)],
                    ]);
                }

                $playedAt = CarbonImmutable::createFromFormat('Y-m-d\TH:i:s', $data->playedAt, 'UTC');

                if (! $playedAt instanceof CarbonImmutable) {
                    throw new LogicException('Play Time Failed: the rules already accepted this format');
                }

                /** @var PlayEvent $playEvent */
                $playEvent = PlayEvent::query()->create([
                    'member_id' => $member->id,
                    'user_id' => $userId,
                    'play_event_import_id' => $playEventImportId,
                    'card' => $data->card,
                    'club' => $data->club,
                    'machine' => $data->machine,
                    'bet_id' => $data->betId,
                    'played_at' => $playedAt,
                    'stake_eur' => $data->stakeEur,
                    'points' => Points::fromStakeEuros($data->stakeEur),
                    'status' => $data->status,
                ]);

                return $playEvent;
            });
        } catch (UniqueConstraintViolationException) {
            throw new DuplicatePlayEventException;
        }
    }
}
