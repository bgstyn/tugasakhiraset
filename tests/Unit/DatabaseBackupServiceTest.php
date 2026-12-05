<?php

namespace Tests\Unit;

use App\Services\DatabaseBackup;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;

class DatabaseBackupServiceTest extends TestCase
{
    private string $temporaryStorage;

    protected function setUp(): void
    {
        parent::setUp();
        $this->temporaryStorage = sys_get_temp_dir().'/database-backup-service-'.bin2hex(random_bytes(8));
        mkdir($this->temporaryStorage, 0700);
        $this->app->useStoragePath($this->temporaryStorage);
        config(['database.default' => 'mysql', 'database.connections.mysql' => [
            'driver' => 'mysql', 'host' => '127.0.0.1', 'port' => 3306, 'database' => 'test_backup',
            'username' => 'backup_user', 'password' => 'test-only-secret',
        ]]);
    }

    protected function tearDown(): void
    {
        // Only the explicitly created test directory is eligible for cleanup.
        if (str_starts_with($this->temporaryStorage, sys_get_temp_dir().'/database-backup-service-')) {
            (new Filesystem)->deleteDirectory($this->temporaryStorage);
        }
        parent::tearDown();
    }

    public function test_dump_compresses_sql_and_removes_credentials_and_plaintext(): void
    {
        $sql = "-- MySQL dump\nCREATE TABLE sample (id int);\nINSERT INTO sample VALUES (1);\n";
        Process::fake(function ($process) use ($sql) {
            $command = $process->command;
            $this->assertContains('--single-transaction', $command);
            $this->assertNotContains('--password=test-only-secret', $command);
            foreach ($command as $argument) {
                if (str_starts_with($argument, '--defaults-extra-file=')) {
                    $this->assertStringContainsString('password="test-only-secret"', file_get_contents(substr($argument, strlen('--defaults-extra-file='))));
                }
                if (str_starts_with($argument, '--result-file=')) {
                    file_put_contents(substr($argument, strlen('--result-file=')), $sql);
                }
            }

            return Process::result();
        });
        $path = (new DatabaseBackup)->create();
        $this->assertSame($sql, gzdecode(file_get_contents($path)));
        $this->assertSame([realpath($path)], array_map('realpath', glob($this->temporaryStorage.'/app/private/database-backups/*')));
        unlink($path);
    }

    public function test_failed_dump_does_not_leave_a_partial_backup_or_leak_process_output(): void
    {
        Process::fake(['*' => Process::result(errorOutput: 'test-only-secret internal detail', exitCode: 1)]);
        try {
            (new DatabaseBackup)->create();
            $this->fail('Expected backup failure');
        } catch (\RuntimeException $exception) {
            $this->assertStringNotContainsString('test-only-secret', $exception->getMessage());
            $this->assertSame([], glob($this->temporaryStorage.'/app/private/database-backups/*'));
        }
    }
}
