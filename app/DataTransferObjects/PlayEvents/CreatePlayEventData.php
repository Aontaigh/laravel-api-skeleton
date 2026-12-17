<?php

declare(strict_types=1);

namespace App\DataTransferObjects\PlayEvents;

/**
 * Validated input for recording one Play Event.
 */
final readonly class CreatePlayEventData
{
    /*
    |--------------------------------------------------------------------------
    | Constructor
    |--------------------------------------------------------------------------
    */

    /**
     * Create a new CreatePlayEventData value object.
     *
     * @param string $club     the source club code
     * @param string $machine  the machine code
     * @param string $betId    the source bet ID
     * @param string $card     the Member card
     * @param string $playedAt the play time, `Y-m-d\TH:i:s`, with no offset
     * @param string $stakeEur the stake as a decimal string
     * @param string $status   the source status, `ok`
     */
    public function __construct(
        public string $club,
        public string $machine,
        public string $betId,
        public string $card,
        public string $playedAt,
        public string $stakeEur,
        public string $status,
    ) {}

    /*
    |--------------------------------------------------------------------------
    | Public
    |--------------------------------------------------------------------------
    */

    /**
     * The payload shape `PlayEventRuleSet` validates.
     *
     * @return array{club: string, machine: string, bet_id: string, card: string, played_at: string, stake_eur: string, status: string}
     */
    public function toPayload(): array
    {
        return [
            'club' => $this->club,
            'machine' => $this->machine,
            'bet_id' => $this->betId,
            'card' => $this->card,
            'played_at' => $this->playedAt,
            'stake_eur' => $this->stakeEur,
            'status' => $this->status,
        ];
    }
}
