<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Member;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Factory for creating Member model instances in tests.
 *
 * @extends Factory<Member>
 */
final class MemberFactory extends Factory
{
    /*
    |--------------------------------------------------------------------------
    | Public
    |--------------------------------------------------------------------------
    */

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed> the default Member attributes
     */
    public function definition(): array
    {
        return [
            'card' => fake()->unique()->bothify('VC-######'),
            'name' => fake()->name(),
        ];
    }
}
