<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\AssetApproval;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ApprovalSchemaBackupTest extends TestCase
{
    use RefreshDatabase;

    public function test_snapshot_is_skipped_when_migration_is_already_applied(): void
    {
        $backup = require base_path('scripts/backup-approval-schema.php');
        $this->assertNull($backup($this->app));
    }

    public function test_pending_migration_gets_a_private_complete_snapshot_without_changing_records(): void
    {
        $asset = Asset::create(['name' => 'Backup test', 'asset_id' => 'BACKUP-001', 'government_inventory_number' => 'INV-BACKUP-001', 'year' => 2026]);
        $approval = AssetApproval::create([
            'asset_id' => $asset->id, 'asset_name' => $asset->name, 'type' => 'write_off',
            'previous_status' => 'rusak', 'reason' => 'Catatan dengan karakter é dan & untuk backup.',
            'requested_by_name' => 'Staf uji', 'requested_by_position' => 'Teknisi', 'status' => 'pending',
        ]);
        DB::table('migrations')->where('migration', '2026_12_01_000001_add_requested_status_to_asset_approvals')->delete();
        $temporary = sys_get_temp_dir().'/approval-backup-test-'.bin2hex(random_bytes(8));
        $this->app->useStoragePath($temporary);
        try {
            $backup = require base_path('scripts/backup-approval-schema.php');
            $path = $backup($this->app);
            $this->assertFileExists($path);
            $record = json_decode(trim(file_get_contents($path)), true, flags: JSON_THROW_ON_ERROR);
            $manifest = json_decode(file_get_contents(dirname($path).'/manifest.json'), true, flags: JSON_THROW_ON_ERROR);
            $this->assertSame($approval->reason, $record['reason']);
            $this->assertSame($approval->id, $record['id']);
            $this->assertSame(1, $manifest['rows']);
            $this->assertSame(hash_file('sha256', $path), $manifest['sha256']);
            $this->assertDatabaseCount('asset_approvals', 1);
            $this->assertSame('pending', $approval->fresh()->status);
        } finally {
            $resolved = realpath($temporary);
            if ($resolved !== false && str_starts_with($resolved, realpath(sys_get_temp_dir()).DIRECTORY_SEPARATOR.'approval-backup-test-')) {
                File::deleteDirectory($resolved);
            }
        }
    }
}
