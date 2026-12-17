<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\PlayEvents\ImportPlayEventsAction;
use App\DataTransferObjects\PlayEvents\ImportPlayEventsContext;
use App\Exceptions\InvalidPlayEventImportException;
use Illuminate\Console\Command;
use Throwable;

/**
 * Imports a club export from a filesystem path.
 *
 * The command does not parse the CSV and does not call `CreatePlayEventAction`.
 * Both of those live in `ImportPlayEventsAction`, which the upload endpoint
 * calls as well. It is not registered with the scheduler.
 */
final class ImportPlayEventsCommand extends Command
{
    /*
    |--------------------------------------------------------------------------
    | Properties
    |--------------------------------------------------------------------------
    */

    /**
     * The name and signature of the console command.
     *
     * The path is an argument so the demo can point at a copied sample. The
     * command does not hard-code a directory outside this application.
     *
     * @var string
     */
    protected $signature = 'play-events:import {path}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Import Play Events from a Club Export CSV';

    /*
    |--------------------------------------------------------------------------
    | Public
    |--------------------------------------------------------------------------
    */

    /**
     * Import the file and print one line per data row.
     *
     * Exit 0 when the Action returns a result, including a file whose rows were
     * all skipped. Exit 1 when the file cannot be processed, or when an
     * unexpected failure escapes the Action. The unexpected path does not print
     * the exception text, so a database error does not put SQL on the terminal.
     *
     * @param  ImportPlayEventsAction $action the shared import Action
     * @return int                    the process exit code
     */
    public function handle(ImportPlayEventsAction $action): int
    {
        $path = $this->argument('path');

        try {
            $result = $action->execute($path, ImportPlayEventsContext::forCommand($path));
        } catch (InvalidPlayEventImportException $exception) {
            $this->error('Error: '.$exception->commandReason());

            return self::FAILURE;
        } catch (Throwable $exception) {
            report($exception);
            $this->error('Error: The import could not be completed.');

            return self::FAILURE;
        }

        foreach ($result->lines as $line) {
            $this->line($line->commandText());
        }

        $this->line('Created Count: '.$result->import->created_count);
        $this->line('Skipped Duplicate Count: '.$result->import->skipped_duplicate_count);
        $this->line('Skipped Invalid Count: '.$result->import->skipped_invalid_count);

        if ($result->errorsTruncated) {
            $this->line('Invalid Row List Was Cut at 50');
        }

        if ($result->linesTruncated) {
            $this->line('Row List Was Cut at 50');
        }

        return self::SUCCESS;
    }
}
