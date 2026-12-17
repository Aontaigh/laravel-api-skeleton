<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\MemberFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A club Member identified by a card.
 *
 * The points balance is not a column. The Member index computes it with `withSum`
 * so a bet and its points cannot drift onto a second table.
 *
 * @property int                             $id
 * @property string                          $card
 * @property string                          $name
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
final class Member extends Model
{
    /*
    |--------------------------------------------------------------------------
    | Traits
    |--------------------------------------------------------------------------
    */

    /** @use HasFactory<MemberFactory> */
    use HasFactory;

    /*
    |--------------------------------------------------------------------------
    | Properties
    |--------------------------------------------------------------------------
    */

    /**
     * Attributes that may be mass-assigned for a Member.
     *
     * The card is the stable identity. There is no update endpoint in this slice, so the
     * copy of `card` on a Play Event cannot drift from this row.
     *
     * @var list<string>
     */
    protected $fillable = [
        'card',
        'name',
    ];

    /*
    |--------------------------------------------------------------------------
    | Relationships
    |--------------------------------------------------------------------------
    */

    /**
     * Get the Play Events recorded for the Member.
     *
     * @return HasMany<PlayEvent, $this> the Play Events relationship
     */
    public function playEvents(): HasMany
    {
        return $this->hasMany(PlayEvent::class);
    }
}
