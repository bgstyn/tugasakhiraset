<?php

namespace App\Console\Commands;

use App\Services\DatabaseBackup;
use Illuminate\Console\Command;
use RuntimeException;

class BackupDatabase extends Command
{
    protected $signature = 'database:backup {--stdout : Stream gzip to stdout for encryption by the backup runner}';

    protected $description = 'Create a private MySQL SQL gzip backup without changing data';

    public function handle(DatabaseBackup $backup): int
    {
        if (! $this->option('stdout')) {
            $this->error('Gunakan --stdout dan arahkan ke file pribadi atau proses enkripsi.');

            return self::FAILURE;
        }
        try {
            $path = $backup->create();
            try {
                if (readfile($path) === false) {
                    throw new RuntimeException('Backup tidak dapat dibaca.');
                }
            } finally {
                unlink($path);
            }

            return self::SUCCESS;
        } catch (RuntimeException $exception) {
            fwrite(STDERR, $exception->getMessage().PHP_EOL);

            return self::FAILURE;
        }
    }
}
