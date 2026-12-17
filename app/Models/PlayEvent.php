<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\PlayEventFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One recorded bet and the points credited for it.
 *
 * The bet and `points` are the same insert, so a bet cannot be stored without its
 * points. `(club, bet_id)` is unique. There is no update and no delete endpoint:
 * the ledger is append-only. `card` is copied at insert time so the index can
 * filter on a column. This slice has no Member update, so the copy cannot drift.
 *
 * @property int                             $id
 * @property int                             $member_id
 * @property int|null                        $user_id
 * @property int|null                        $play_event_import_id
 * @property string                          $card
 * @property string                          $club
 * @property string                          $machine
 * @property string                          $bet_id
 * @property \Illuminate\Support\Carbon      $played_at
 * @property string                          $stake_eur
 * @property int                             $points
 * @property string                          $status
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
final class PlayEvent extends Model
{
    /*
    |--------------------------------------------------------------------------
    | Traits
    |--------------------------------------------------------------------------
    */

    /** @use HasFactory<PlayEventFactory> */
    use HasFactory;

    /*
    |--------------------------------------------------------------------------
    | Properties
    |--------------------------------------------------------------------------
    */

    /**
     * Attributes the ledger writer may persist.
     *
     * Every column of the bet is assigned in one `create()`. The key and timestamps
     * stay framework-managed. There is no update path.
     *
     * @var list<string>
     */
    protected $fillable = [
        'member_id',
        'user_id',
        'play_event_import_id',
        'card',
        'club',
        'machine',
        'bet_id',
        'played_at',
        'stake_eur',
        'points',
        'status',
    ];

    /*
    |--------------------------------------------------------------------------
    | Casts
    |--------------------------------------------------------------------------
    */

    /**
     * Get the attribute casts for the model.
     *
     * `stake_eur` stays a decimal string. Money is never a float. `played_at` values
     * in the club export have no offset and are stored as UTC.
     *
     * @return array<string, string> a map of attribute name to cast type
     */
    protected function casts(): array
    {
        return [
            'played_at' => 'datetime',
            'stake_eur' => 'decimal:2',
            'points' => 'integer',
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Relationships
    |--------------------------------------------------------------------------
    */

    /**
     * Get the Member the bet was recorded against.
     *
     * @return BelongsTo<Member, $this> the Member relationship
     */
    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    /**
     * Get the User who recorded the bet.
     *
     * Null when the command imported the file. A single post and an upload
     * both set it on the same insert as the points.
     *
     * @return BelongsTo<User, $this> the User relationship
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the import that credited the bet.
     *
     * Null for a single post. An import sets it on the same insert as the
     * points, so a later failure to update the import's counts does not
     * detach the bet.
     *
     * @return BelongsTo<PlayEventImport, $this> the import relationship
     */
    public function playEventImport(): BelongsTo
    {
        return $this->belongsTo(PlayEventImport::class);
    }
}
