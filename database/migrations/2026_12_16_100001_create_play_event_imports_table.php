<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Creates the `play_event_imports` table.
 *
 * One append-only row per attempt, including a file the parser rejects. The CSV
 * bytes are not stored: `original_filename` is a label, never a path that is opened.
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
        Schema::create('play_event_imports', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('source');
            $table->string('original_filename', 255)->nullable();
            $table->string('outcome');
            $table->unsignedInteger('created_count');
            $table->unsignedInteger('skipped_duplicate_count');
            $table->unsignedInteger('skipped_invalid_count');
            $table->string('message')->nullable();
            $table->timestamps();

            $table->index('created_at');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down(): void
    {
        Schema::dropIfExists('play_event_imports');
    }
};
