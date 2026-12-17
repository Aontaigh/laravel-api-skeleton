<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Member;
use App\Models\PlayEvent;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Factory for creating Play Event model instances in tests.
 *
 * @extends Factory<PlayEvent>
 */
final class PlayEventFactory extends Factory
{
    /*
    |--------------------------------------------------------------------------
    | Public
    |--------------------------------------------------------------------------
    */

    /**
     * Define the model's default state.
     *
     * `card` defaults to a sample card. Tests that care about the Member copy
     * pass `card` explicitly. The unique `bet_id` keeps repeated factory rows
     * from colliding on `(club, bet_id)`.
     *
     * @return array<string, mixed> the default Play Event attributes
     */
    public function definition(): array
    {
        return [
            'member_id' => Member::factory(),
            'card' => 'VC-100231',
            'club' => 'ARK',
            'machine' => 'M07',
            'bet_id' => fake()->unique()->bothify('ARK-M##-######'),
            'played_at' => '2026-12-08 19:02:11',
            'stake_eur' => '20.00',
            'points' => 20,
            'status' => 'ok',
        ];
    }
}
