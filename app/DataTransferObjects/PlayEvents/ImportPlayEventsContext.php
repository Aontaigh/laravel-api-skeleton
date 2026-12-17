<?php

declare(strict_types=1);

namespace App\DataTransferObjects\PlayEvents;

use App\Enums\PlayEventImportSource;

/**
 * Who started an import, and the basename stored as a label.
 *
 * The basename is never opened as a path. The upload passes PHP's temporary
 * path separately. The command passes the path argument separately.
 */
final readonly class ImportPlayEventsContext
{
    /*
    |--------------------------------------------------------------------------
    | Constants
    |--------------------------------------------------------------------------
    */

    /**
     * Maximum characters stored in `original_filename`.
     *
     * The column is `varchar(255)`. A longer client name is cut so the audit
     * insert cannot fail on the label alone.
     *
     * @var int
     */
    public const MAX_FILENAME_LENGTH = 255;

    /*
    |--------------------------------------------------------------------------
    | Constructor
    |--------------------------------------------------------------------------
    */

    /**
     * Create a new ImportPlayEventsContext.
     *
     * @param int|null              $userId           the uploading User, or null for the command
     * @param PlayEventImportSource $source           command or upload
     * @param string|null           $originalFilename the basename label, already capped
     */
    public function __construct(
        public ?int $userId,
        public PlayEventImportSource $source,
        public ?string $originalFilename,
    ) {}

    /*
    |--------------------------------------------------------------------------
    | Public
    |--------------------------------------------------------------------------
    */

    /**
     * Context for an Artisan import.
     *
     * Stores the basename of the path, not the directory.
     *
     * @param  string $path the filesystem path the command received
     * @return self   the command context
     */
    public static function forCommand(string $path): self
    {
        return new self(
            userId: null,
            source: PlayEventImportSource::Command,
            originalFilename: self::displayName($path),
        );
    }

    /**
     * Context for an authenticated upload.
     *
     * @param  int    $userId         the uploading User ID
     * @param  string $clientFilename the client filename, which may contain directories
     * @return self   the upload context
     */
    public static function forUpload(int $userId, string $clientFilename): self
    {
        return new self(
            userId: $userId,
            source: PlayEventImportSource::Upload,
            originalFilename: self::displayName($clientFilename),
        );
    }

    /**
     * Basename only, capped at the column width.
     *
     * Backslashes are treated as separators so a client filename cannot smuggle
     * a directory into the label. The result is never passed to `fopen`.
     *
     * @param  string      $path a filesystem path or a client filename
     * @return string|null the label, or null when there is no basename
     */
    public static function displayName(string $path): ?string
    {
        $normalised = str_replace('\\', '/', $path);
        $basename = basename($normalised);

        $basename = preg_replace('/[\x00-\x1F\x7F]/', '', $basename) ?? '';

        if ($basename === '' || $basename === '.' || $basename === '/') {
            return null;
        }

        if (mb_strlen($basename) <= self::MAX_FILENAME_LENGTH) {
            return $basename;
        }

        return mb_substr($basename, 0, self::MAX_FILENAME_LENGTH);
    }
}
