<?php

use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return static function (Application $app): ?string {
    $migration = '2026_12_01_000001_add_requested_status_to_asset_approvals';
    if (! Schema::hasTable('asset_approvals') || ! Schema::hasTable('migrations')
        || DB::table('migrations')->where('migration', $migration)->exists()) {
        return null;
    }
    $directory = $app->storagePath('app/private/schema-backups/status-correction/'.gmdate('Ymd-His').'-'.bin2hex(random_bytes(6)));
    if (! mkdir($directory, 0700, true) && ! is_dir($directory)) {
        throw new RuntimeException('Cannot create private approval backup directory');
    }
    $file = $directory.'/asset_approvals.jsonl';
    $stream = fopen($file, 'xb');
    if ($stream === false) {
        throw new RuntimeException('Cannot create approval backup file');
    }
    chmod($file, 0600);
    try {
        $count = DB::transaction(function () use ($stream) {
            $count = 0;
            foreach (DB::table('asset_approvals')->orderBy('id')->cursor() as $record) {
                $line = json_encode($record, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)."\n";
                if (fwrite($stream, $line) !== strlen($line)) {
                    throw new RuntimeException('Incomplete approval backup write');
                }
                $count++;
            }

            return $count;
        });
        if (! fflush($stream) || (function_exists('fsync') && ! fsync($stream))) {
            throw new RuntimeException('Cannot flush approval backup');
        }
    } finally {
        fclose($stream);
    }
    $manifest = json_encode([
        'migration' => $migration, 'created_at_utc' => gmdate(DATE_ATOM), 'rows' => $count,
        'sha256' => hash_file('sha256', $file), 'columns' => Schema::getColumnListing('asset_approvals'),
    ], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT);
    if (file_put_contents($directory.'/manifest.json', $manifest, LOCK_EX) !== strlen($manifest)) {
        throw new RuntimeException('Incomplete approval backup manifest write');
    }
    chmod($directory.'/manifest.json', 0600);
    echo 'Private approval snapshot: '.$file.' ('.$count." rows)\n";

    return $file;
};
