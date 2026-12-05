<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use RuntimeException;
use Throwable;

class DatabaseBackup
{
    /** Return a private SQL gzip file. The caller must remove it after use. */
    public function create(): string
    {
        $connection = DB::connection()->getConfig();
        if (($connection['driver'] ?? null) !== 'mysql' || empty($connection['database'])) {
            throw new RuntimeException('Backup ini membutuhkan koneksi MySQL yang sudah dikonfigurasi.');
        }

        $directory = storage_path('app/private/database-backups');
        if (! is_dir($directory) && ! mkdir($directory, 0700, true) && ! is_dir($directory)) {
            throw new RuntimeException('Direktori backup tidak dapat dibuat.');
        }
        chmod($directory, 0700);
        $credentials = tempnam($directory, 'credentials-');
        $sql = tempnam($directory, 'dump-');
        $archive = $sql.'.sql.gz';
        $input = $output = null;
        try {
            if ($credentials === false || $sql === false) {
                throw new RuntimeException('File sementara backup tidak dapat dibuat.');
            }
            chmod($credentials, 0600);
            chmod($sql, 0600);
            $quote = static fn ($value) => '"'.str_replace(['\\', '"', "\n", "\r"], ['\\\\', '\\"', '\\n', '\\r'], (string) $value).'"';
            $options = "[client]\nuser=".$quote($connection['username'])."\npassword=".$quote($connection['password'] ?? '')."\n";
            file_put_contents($credentials, $options);
            $command = ['mysqldump', '--defaults-extra-file='.$credentials,
                '--single-transaction', '--quick', '--skip-lock-tables', '--no-tablespaces', '--set-gtid-purged=OFF',
                '--hex-blob', '--result-file='.$sql];
            if (! empty($connection['unix_socket'])) {
                $command[] = '--socket='.$connection['unix_socket'];
            } else {
                $command[] = '--host='.($connection['host'] ?? '127.0.0.1');
                $command[] = '--port='.($connection['port'] ?? 3306);
            }
            $command[] = $connection['database'];
            $result = Process::timeout(240)->run($command);
            if (! $result->successful() || ! is_file($sql) || filesize($sql) === 0) {
                throw new RuntimeException('MySQL gagal membuat backup. Periksa akses database, ruang disk, dan mysqldump di VPS.');
            }
            $input = fopen($sql, 'rb');
            $previousMask = umask(0077);
            try {
                $output = gzopen($archive, 'wb6');
            } finally {
                umask($previousMask);
            }
            if (! $input || ! $output) {
                throw new RuntimeException('Arsip backup tidak dapat ditulis.');
            }
            chmod($archive, 0600);
            while (! feof($input)) {
                $chunk = fread($input, 65536);
                if ($chunk === false || gzwrite($output, $chunk) !== strlen($chunk)) {
                    throw new RuntimeException('Arsip backup tidak selesai ditulis.');
                }
            }
            $closed = gzclose($output);
            $output = null;
            if (! $closed) {
                throw new RuntimeException('Arsip backup tidak selesai ditutup.');
            }

            return $archive;
        } catch (Throwable $exception) {
            if (is_resource($output)) {
                gzclose($output);
                $output = null;
            }
            if (is_file($archive)) {
                unlink($archive);
            }
            // Never include process output/credentials in a web error or log.
            throw new RuntimeException('Backup database gagal. Periksa koneksi MySQL, ruang disk, dan ketersediaan mysqldump.', 0);
        } finally {
            if (is_resource($input)) {
                fclose($input);
            }
            foreach ([$credentials, $sql] as $temporary) {
                if ($temporary !== false && is_file($temporary)) {
                    unlink($temporary);
                }
            }
        }
    }
}
