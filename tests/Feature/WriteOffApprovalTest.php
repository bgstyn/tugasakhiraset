<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\AssetApproval;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WriteOffApprovalTest extends TestCase
{
    use RefreshDatabase;

    private function asset(string $status = 'write_off'): Asset
    {
        return Asset::create([
            'asset_id' => 'CORRECTION-001', 'government_inventory_number' => 'INV-CORRECTION-001',
            'name' => 'Aset arsip', 'year' => 2026, 'status' => $status, 'building' => 'Gedung TI',
            'floor' => '1', 'room' => 'Gudang Arsip', 'category' => 'Monitor', 'brand' => 'Merek', 'model' => 'Model',
        ]);
    }

    private function editPayload(Asset $asset, string $target): array
    {
        return ['status' => $target, 'status_reason' => 'Status awal salah dicatat dan perlu diperiksa kembali.'] + $asset->only([
            'name', 'government_inventory_number', 'year', 'building', 'floor', 'room', 'category', 'brand', 'model',
        ]);
    }

    private function requestChange(Asset $asset, User $staff): AssetApproval
    {
        $this->actingAs($staff)->from(route('assets.show', $asset))
            ->patch(route('assets.updateStatus', $asset), ['status' => 'rusak', 'status_reason' => 'Kondisi perangkat perlu diperiksa kembali.'])
            ->assertRedirect(route('assets.show', $asset))->assertSessionHas('success');

        return AssetApproval::sole();
    }

    public function test_staff_edit_creates_pending_request_and_preserves_actual_status(): void
    {
        $asset = $this->asset();
        $staff = User::factory()->create(['role' => 'teknisi', 'position' => null]);
        $payload = ['name' => 'Nama aset diperbaiki'] + $this->editPayload($asset, 'rusak');
        $this->actingAs($staff)->put(route('assets.update', $asset), $payload)
            ->assertRedirect(route('assets.show', $asset))->assertSessionHas('success');
        $this->assertDatabaseHas('assets', ['id' => $asset->id, 'status' => 'write_off', 'name' => 'Nama aset diperbaiki']);
        $request = AssetApproval::sole();
        $this->assertSame('rusak', $request->requested_status);
        $this->assertSame('write_off', $request->previous_status);
        $this->assertSame('pending', $request->status);
        $this->get(route('assets.show', $asset))->assertOk()->assertSee('Write Off → Rusak');
        $this->get(route('assets.edit', $asset))->assertOk()->assertSee('Pengajuan status sedang menunggu');
        $this->actingAs(User::factory()->create(['role' => 'administrator']))->get(route('admin.approvals.index'))
            ->assertOk()->assertViewHas('pendingCount', 1)->assertSee('Perubahan Write Off ke Rusak');
    }

    public function test_admin_approval_applies_status_once_and_updates_lifecycle(): void
    {
        $asset = $this->asset();
        $request = $this->requestChange($asset, User::factory()->create(['role' => 'teknisi']));
        $this->patch(route('admin.approvals.approve', $request))->assertForbidden();
        $this->assertSame('write_off', $asset->fresh()->status);
        $this->actingAs(User::factory()->create(['role' => 'administrator', 'position' => null]))
            ->patch(route('admin.approvals.approve', $request))->assertRedirect()->assertSessionHas('success');
        $this->assertSame('rusak', $asset->fresh()->status);
        $this->assertSame('Gudang Jurusan', $asset->fresh()->room);
        $this->assertSame('approved', $request->fresh()->status);
        $this->assertDatabaseHas('asset_histories', ['asset_id' => $asset->id, 'action' => 'approval_approved']);
        $count = $asset->histories()->count();
        $this->patchJson(route('admin.approvals.approve', $request))->assertUnprocessable();
        $this->assertSame($count, $asset->histories()->count());
    }

    public function test_rejection_preserves_write_off_and_allows_a_new_request(): void
    {
        $asset = $this->asset();
        $staff = User::factory()->create(['role' => 'teknisi']);
        $request = $this->requestChange($asset, $staff);
        $this->actingAs(User::factory()->create(['role' => 'administrator']))
            ->patch(route('admin.approvals.reject', $request), ['rejection_reason' => 'Dokumen belum mendukung koreksi.'])->assertRedirect();
        $this->assertSame('write_off', $asset->fresh()->status);
        $this->assertSame('rejected', $request->fresh()->status);
        $this->actingAs($staff)->patch(route('assets.updateStatus', $asset), [
            'status' => 'rusak', 'status_reason' => 'Dokumen pendukung sudah diperbaiki kembali.',
        ])->assertRedirect()->assertSessionHas('success');
        $this->assertSame(1, AssetApproval::where('status', 'pending')->count());
    }

    public function test_duplicate_request_rolls_back_other_edits_in_the_same_submission(): void
    {
        $asset = $this->asset();
        $staff = User::factory()->create(['role' => 'teknisi']);
        $this->requestChange($asset, $staff);
        $this->putJson(route('assets.update', $asset), ['name' => 'Perubahan kedua tidak boleh tersimpan'] + $this->editPayload($asset, 'standby'))
            ->assertUnprocessable()->assertJsonValidationErrors('status');
        $this->assertSame(1, AssetApproval::count());
        $this->assertSame('Aset arsip', $asset->fresh()->name);
        $this->assertSame('write_off', $asset->fresh()->status);
    }

    public function test_stale_request_cannot_overwrite_a_later_status(): void
    {
        $asset = $this->asset();
        $request = $this->requestChange($asset, User::factory()->create());
        Asset::whereKey($asset->id)->update(['status' => 'maintenance']);
        $this->actingAs(User::factory()->create(['role' => 'administrator']))
            ->patchJson(route('admin.approvals.approve', $request))->assertUnprocessable()->assertJsonValidationErrors('approval');
        $this->assertSame('maintenance', $asset->fresh()->status);
        $this->assertSame('pending', $request->fresh()->status);
    }

    public function test_staff_cannot_bypass_sensitive_status_approval_using_edit(): void
    {
        $asset = $this->asset('standby');
        $this->actingAs(User::factory()->create(['role' => 'teknisi']))
            ->put(route('assets.update', $asset), $this->editPayload($asset, 'fraud'))->assertRedirect();
        $this->assertSame('pending_fraud_approval', $asset->fresh()->status);
        $approval = AssetApproval::sole();
        $this->assertNull($approval->requested_status);
        $this->assertSame('fraud', $approval->type);
    }

    public function test_admin_can_correct_status_directly_with_audit(): void
    {
        $asset = $this->asset();
        $this->actingAs(User::factory()->create(['role' => 'administrator']))
            ->put(route('assets.update', $asset), $this->editPayload($asset, 'rusak'))->assertRedirect();
        $this->assertSame('rusak', $asset->fresh()->status);
        $this->assertDatabaseCount('asset_approvals', 0);
        $this->assertDatabaseHas('asset_histories', ['asset_id' => $asset->id, 'action' => 'status_change']);
    }
}
