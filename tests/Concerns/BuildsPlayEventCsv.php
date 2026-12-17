<?php

declare(strict_types=1);

namespace Tests\Concerns;

/**
 * Writes club-export CSV fixtures for Play Event import tests.
 */
trait BuildsPlayEventCsv
{
    /**
     * The sample club export: five creditable rows, one duplicate, two invalid.
     *
     * Data row 5 repeats `ARK-M12-004411`. Data row 6 is an unknown card.
     * Data row 7 has a blank card.
     *
     * @return string the CSV contents
     */
    protected function sampleClubExport(): string
    {
        return <<<'CSV'
club,machine,bet_id,card,played_at,stake_eur,status
ARK,M07,ARK-M07-000981,VC-100231,2026-12-08T19:02:11,20.00,ok
ARK,M07,ARK-M07-000982,VC-100231,2026-12-08T19:04:40,10.00,ok
ARK,M12,ARK-M12-004410,VC-100877,2026-12-08T20:15:03,50.00,ok
ARK,M12,ARK-M12-004411,VC-100877,2026-12-08T20:16:30,7.50,ok
ARK,M12,ARK-M12-004411,VC-100877,2026-12-08T20:16:30,7.50,ok
ARK,M03,ARK-M03-000120,VC-999999,2026-12-08T21:40:00,15.00,ok
ARK,M03,ARK-M03-000121,,2026-12-08T21:41:12,5.00,ok
ARK,M07,ARK-M07-000983,VC-100452,2026-12-08T22:05:59,25.00,ok
CSV;
    }

    /**
     * Write CSV contents under a fresh directory and return the file path.
     *
     * The directory is part of the path so a test can prove the audit label
     * stores the basename and not the folder.
     *
     * @param  string $contents the CSV text
     * @param  string $filename the basename to store
     * @return string the absolute path
     */
    protected function writePlayEventCsv(string $contents, string $filename = 'club.csv'): string
    {
        $directory = sys_get_temp_dir().'/play-events-'.bin2hex(random_bytes(4));
        mkdir($directory);
        $path = $directory.'/'.$filename;
        file_put_contents($path, $contents);

        return $path;
    }
}
