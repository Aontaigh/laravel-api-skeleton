<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\PlayEventImportOutcome;
use App\Enums\PlayEventImportSource;
use Database\Factories\PlayEventImportFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One attempt to import a club export.
 *
 * The row records who ran it and what it did. It does not store the CSV. Cell
 * messages stay on the command output and on that response's `meta`. `user_id`
 * is null for the Artisan command. There is no update and no delete endpoint.
 *
 * @property int                             $id
 * @property int|null                        $user_id
 * @property PlayEventImportSource           $source
 * @property string|null                     $original_filename
 * @property PlayEventImportOutcome          $outcome
 * @property int                             $created_count
 * @property int                             $skipped_duplicate_count
 * @property int                             $skipped_invalid_count
 * @property string|null                     $message
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
final class PlayEventImport extends Model
{
    /*
    |--------------------------------------------------------------------------
    | Traits
    |--------------------------------------------------------------------------
    */

    /** @use HasFactory<PlayEventImportFactory> */
    use HasFactory;

    /*
    |--------------------------------------------------------------------------
    | Properties
    |--------------------------------------------------------------------------
    */

    /**
     * Attributes the import writer may persist.
     *
     * Counts and the file-level message are written once, after the attempt.
     * `original_filename` is the basename only and is never opened as a path.
     *
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'source',
        'original_filename',
        'outcome',
        'created_count',
        'skipped_duplicate_count',
        'skipped_invalid_count',
        'message',
    ];

    /*
    |--------------------------------------------------------------------------
    | Casts
    |--------------------------------------------------------------------------
    */

    /**
     * Get the attribute casts for the model.
     *
     * @return array<string, string> a map of attribute name to cast type
     */
    protected function casts(): array
    {
        return [
            'source' => PlayEventImportSource::class,
            'outcome' => PlayEventImportOutcome::class,
            'created_count' => 'integer',
            'skipped_duplicate_count' => 'integer',
            'skipped_invalid_count' => 'integer',
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Relationships
    |--------------------------------------------------------------------------
    */

    /**
     * Get the User who uploaded the file.
     *
     * Null when the Artisan command ran the import. The foreign key is set null
     * if that User is later removed, so the audit row remains.
     *
     * @return BelongsTo<User, $this> the User relationship
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
