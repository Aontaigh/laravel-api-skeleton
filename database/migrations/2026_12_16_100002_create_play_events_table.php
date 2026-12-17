<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Creates the `play_events` table.
 *
 * `(club, bet_id)` is the replay guard. The insert is the check: a second bet with the
 * same pair fails the unique index, and the write path turns that into a refusal. A
 * validation `unique` rule would race with a concurrent insert, so it is not used.
 *
 * `user_id` and `play_event_import_id` are written on the same insert as the points.
 * A single post has a user and no import. The command has an import and no user.
 * The import table is created first so this foreign key can live here.
 */
return new class extends Migration
{
    /*
    |--------------------------------------------------------------------------
    | Public
    |--------------------------------------------------------------------------
    */

    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up(): void
    {
        Schema::create('play_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('member_id')->constrained('members')->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('play_event_import_id')->nullable()->constrained('play_event_imports')->nullOnDelete();
            $table->string('card');
            $table->string('club');
            $table->string('machine');
            $table->string('bet_id');
            $table->dateTime('played_at');
            $table->decimal('stake_eur', 10, 2);
            $table->unsignedInteger('points');
            $table->string('status');
            $table->timestamps();

            $table->unique(['club', 'bet_id']);
            $table->index(['card', 'played_at']);
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down(): void
    {
        Schema::dropIfExists('play_events');
    }
};
