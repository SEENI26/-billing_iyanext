<?php

namespace App\Modules\Platform\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;

/** Writes the whole database to a compressed file. The README says how to put one back. */
class BackupDatabaseCommand extends Command
{
    protected $signature = 'backup:database {--keep=14 : How many backups to keep}';

    protected $description = 'Write a compressed backup of the database and remove the oldest ones';

    public function handle(): int
    {
        $db = config('database.connections.'.config('database.default'));
        $disk = Storage::disk('local');
        $disk->makeDirectory('backups');
        $file = $disk->path('backups/'.$db['database'].'-'.now()->format('Ymd-His').'.sql.gz');
        // Named so that a half-written one can never be taken for a backup.
        $part = "$file.part";

        $dump = new Process([$db['dump_binary'], '--no-defaults', "--host={$db['host']}", "--port={$db['port']}", "--user={$db['username']}",
            // One moment in time, without stopping anyone's work, and with rights to read only. "loose": MariaDB's mysqldump does not know that one.
            '--single-transaction', '--quick', '--no-tablespaces', '--skip-lock-tables', '--loose-set-gtid-purged=OFF', '--hex-blob', $db['database'],
        ], env: ['MYSQL_PWD' => $db['password']], timeout: null);

        touch($part);
        chmod($part, 0600);
        $out = gzopen($part, 'wb6');
        $dump->run(function (string $type, string $data) use ($out) {
            if ($type === Process::OUT) {
                gzwrite($out, $data);
            }
        });
        gzclose($out);

        if (! $dump->isSuccessful() || ! $this->isWhole($part)) {
            unlink($part);
            report(new \RuntimeException('The database backup failed: '.trim($dump->getErrorOutput())));
            $this->error('The backup failed. No file was kept. '.trim($dump->getErrorOutput()));

            return self::FAILURE;
        }
        rename($part, $file);

        // Only after a good one is there.
        $all = array_filter($disk->files('backups'), fn ($name) => str_ends_with($name, '.sql.gz') && str_starts_with(basename($name), $db['database'].'-'));
        rsort($all);
        $disk->delete(array_slice($all, max(1, (int) $this->option('keep'))));
        $this->info("Backup written to $file");

        return self::SUCCESS;
    }

    /** Read back from the disk: a full one can cut the file short although the dump itself went well. */
    private function isWhole(string $file): bool
    {
        $in = gzopen($file, 'rb');
        $end = '';
        while (is_string($data = gzread($in, 1 << 20)) && $data !== '') {
            $end = substr($end.$data, -200);
        }
        gzclose($in);

        return str_contains($end, 'Dump completed');
    }
}
