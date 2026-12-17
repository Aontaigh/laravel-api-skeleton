<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Member;
use Illuminate\Database\Seeder;

/**
 * Seeds the three demo Members the club export credits.
 *
 * These people are demo data. A migration would plant them in every environment
 * that migrates, so the seeder upserts on `card` instead.
 */
final class MemberSeeder extends Seeder
{
    /*
    |--------------------------------------------------------------------------
    | Public
    |--------------------------------------------------------------------------
    */

    /**
     * Upsert the sample cards and names.
     *
     * @return void
     */
    public function run(): void
    {
        $now = now();

        Member::query()->upsert(
            [
                [
                    'card' => 'VC-100231',
                    'name' => 'Member A',
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                [
                    'card' => 'VC-100452',
                    'name' => 'Member B',
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                [
                    'card' => 'VC-100877',
                    'name' => 'Member C',
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
            ],
            ['card'],
            ['name', 'updated_at'],
        );
    }
}
