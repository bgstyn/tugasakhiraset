<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class WriteOffStatusTest extends TestCase
{
    use RefreshDatabase;

    private function asset(): Asset
    {
        return Asset::create([
            'asset_id' => 'WRITE-OFF-EDIT-001', 'name' => 'Monitor arsip',
            'government_inventory_number' => 'INV-WRITE-OFF-EDIT-001',
            'year' => 2026, 'status' => 'write_off', 'category' => 'Monitor',
            'brand' => 'Merek uji', 'model' => 'Model uji', 'building' => 'Gedung TI',
            'floor' => '1', 'room' => 'Gudang Arsip',
        ]);
    }

    private function payload(Asset $asset, array $changes = []): array
    {
        return $changes + $asset->only([
            'name', 'government_inventory_number', 'serial_number', 'year', 'status', 'category',
            'brand', 'model', 'building', 'floor', 'room', 'current_user', 'specification',
        ]);
    }

    public function test_forbidden_change_returns_to_edit_with_field_feedback_and_keeps_data(): void
    {
        $asset = $this->asset();
        $before = $asset->fresh()->getAttributes();
        $this->actingAs(User::factory()->create(['role' => 'teknisi']))->from(route('assets.edit', $asset))
            ->put(route('assets.update', $asset), $this->payload($asset, ['name' => 'Nama yang belum boleh tersimpan', 'status' => 'rusak']))
            ->assertRedirect(route('assets.edit', $asset))->assertSessionHasErrors('status_reason');
        $this->assertSame($before, $asset->fresh()->getAttributes());
        $this->assertDatabaseCount('asset_histories', 0);
    }

    public function test_metadata_can_be_corrected_while_retaining_write_off_with_nullable_profile(): void
    {
        $asset = $this->asset();
        $user = User::factory()->create(['position' => null, 'location' => null]);
        $this->actingAs($user)->withSession(['staff_it' => ['name' => $user->name, 'position' => null, 'location' => null]])
            ->put(route('assets.update', $asset), $this->payload($asset, ['name' => 'Monitor arsip diperbaiki datanya']))
            ->assertRedirect(route('assets.show', $asset))->assertSessionHas('success');
        $this->assertDatabaseHas('assets', ['id' => $asset->id, 'name' => 'Monitor arsip diperbaiki datanya', 'status' => 'write_off']);
    }

    public function test_quick_status_change_returns_a_validation_error_without_a_server_error(): void
    {
        $asset = $this->asset();
        $this->actingAs(User::factory()->create(['role' => 'teknisi']))
            ->patchJson(route('assets.updateStatus', $asset), ['status' => 'rusak'])
            ->assertUnprocessable()->assertJsonValidationErrors('status_reason');
        $this->assertSame('write_off', $asset->fresh()->status);
        $this->assertDatabaseCount('asset_histories', 0);
    }

    public function test_rejected_status_change_does_not_delete_or_replace_existing_photo(): void
    {
        $asset = $this->asset();
        $asset->forceFill(['photo' => 'uploads/assets/original.png'])->saveQuietly();
        $public = sys_get_temp_dir().'/write-off-photo-test-'.bin2hex(random_bytes(8));
        File::makeDirectory($public.'/uploads/assets', 0755, true);
        file_put_contents($public.'/uploads/assets/original.png', 'original-image-bytes');
        $this->app->usePublicPath($public);
        try {
            $this->actingAs(User::factory()->create(['role' => 'teknisi']))->from(route('assets.edit', $asset))
                ->put(route('assets.update', $asset), $this->payload($asset, [
                    'status' => 'rusak', 'photo' => UploadedFile::fake()->image('replacement.png'),
                ]))->assertRedirect(route('assets.edit', $asset))->assertSessionHasErrors('status_reason');
            $this->assertSame('original-image-bytes', file_get_contents($public.'/uploads/assets/original.png'));
            $this->assertCount(1, File::files($public.'/uploads/assets'));
            $this->assertSame('uploads/assets/original.png', $asset->fresh()->photo);
            $this->assertDatabaseCount('asset_histories', 0);
        } finally {
            $resolved = realpath($public);
            $temporaryRoot = realpath(sys_get_temp_dir()).DIRECTORY_SEPARATOR;
            if ($resolved !== false && str_starts_with($resolved, $temporaryRoot.'write-off-photo-test-')) {
                File::deleteDirectory($resolved);
            }
        }
    }
}
