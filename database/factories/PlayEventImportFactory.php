<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\PlayEventImportOutcome;
use App\Enums\PlayEventImportSource;
use App\Models\PlayEventImport;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Factory for creating Play Event import rows in tests.
 *
 * @extends Factory<PlayEventImport>
 */
final class PlayEventImportFactory extends Factory
{
    /*
    |--------------------------------------------------------------------------
    | Public
    |--------------------------------------------------------------------------
    */

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed> the default import attributes
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'source' => PlayEventImportSource::Upload,
            'original_filename' => 'club.csv',
            'outcome' => PlayEventImportOutcome::Imported,
            'created_count' => 0,
            'skipped_duplicate_count' => 0,
            'skipped_invalid_count' => 0,
            'message' => null,
        ];
    }

    /**
     * An import started by the Artisan command, which has no User.
     *
     * @return static the command-sourced state
     */
    public function command(): static
    {
        return $this->state(fn (): array => [
            'user_id' => null,
            'source' => PlayEventImportSource::Command,
        ]);
    }
}
