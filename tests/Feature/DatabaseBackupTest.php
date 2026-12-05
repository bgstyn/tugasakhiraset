<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\DatabaseBackup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DatabaseBackupTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_administrator_can_open_and_download_backups(): void
    {
        $this->get(route('admin.backups.index'))->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create(['role' => 'teknisi']));
        $this->get(route('admin.backups.index'))->assertForbidden();
        $this->post(route('admin.backups.download'))->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => 'administrator']));
        $this->get(route('admin.backups.index'))->assertOk()->assertSee('Unduh backup database');
    }

    public function test_download_is_private_and_temporary_file_is_deleted_after_sending(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'administrator']));
        $file = tempnam(sys_get_temp_dir(), 'database-backup-test-');
        file_put_contents($file, gzencode('-- Test SQL'));
        $this->mock(DatabaseBackup::class, fn ($mock) => $mock->shouldReceive('create')->once()->andReturn($file));
        try {
            $response = $this->post(route('admin.backups.download'))->assertOk()->assertDownload();
            $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
            ob_start();
            $response->baseResponse->sendContent();
            ob_end_clean();
            $this->assertFileDoesNotExist($file);
        } finally {
            if (is_file($file)) {
                unlink($file);
            }
        }
    }

    public function test_backup_failure_returns_feedback_instead_of_a_500(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'administrator']));
        $this->mock(DatabaseBackup::class, fn ($mock) => $mock->shouldReceive('create')->once()->andThrow(new \RuntimeException('Backup gagal.')));
        $this->from(route('admin.backups.index'))->post(route('admin.backups.download'))
            ->assertRedirect(route('admin.backups.index'))->assertSessionHas('error', 'Backup gagal.');
    }
}
