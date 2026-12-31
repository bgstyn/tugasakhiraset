<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\AssetApproval;
use App\Models\AssetHistory;
use App\Models\Location;
use App\Models\MaintenanceLog;
use App\Models\MaintenanceTicket;
use App\Models\TicketHistory;
use App\Models\User;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AllPhotoFormsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Location::create(['kode_ruangan' => 'Lab', 'nama_ruangan' => 'Laboratorium', 'lantai' => 1]);
        Storage::fake('public');
        $this->actingAs(User::factory()->create(['role' => 'teknisi', 'position' => null, 'location' => null]));
    }

    private function data(): array
    {
        return [
            'name' => 'Aset uji semua foto', 'government_inventory_number' => 'INV-ALL-PHOTO-001',
            'year' => 2026, 'status' => 'digunakan', 'category' => 'Monitor', 'brand' => 'Merek', 'model' => 'Model',
            'building' => 'Gedung TI', 'floor' => '1', 'room' => 'Lab',
        ];
    }

    private function asset(): Asset
    {
        return Asset::create(['asset_id' => 'ALL-PHOTO-001'] + $this->data());
    }

    private function maintenance(): array
    {
        return [
            'diagnosis' => 'Adaptor tidak mengalirkan daya.', 'cause' => 'Kabel adaptor putus.',
            'action_taken' => 'Mengganti kabel adaptor.', 'spareparts' => 'Kabel adaptor baru',
            'notes' => 'Diuji selama satu jam dan berfungsi.', 'maintenance_date' => '2026-12-01',
            'photo_before' => UploadedFile::fake()->image('before.png'),
            'photo_after' => UploadedFile::fake()->image('after.jpg'),
        ];
    }

    private function assertPhotoStored(?string $path): void
    {
        $this->assertNotNull($path);
        $this->assertStringStartsWith('storage/', $path);
        Storage::disk('public')->assertExists(substr($path, strlen('storage/')));
    }

    public function test_create_asset_with_a_real_image_uses_public_disk(): void
    {
        $this->post(route('assets.store'), $this->data() + ['photo' => UploadedFile::fake()->image('asset.png')])
            ->assertRedirect(route('assets.index'))->assertSessionHas('success');
        $this->assertPhotoStored(Asset::sole()->photo);
        $this->get(route('assets.show', Asset::sole()))->assertOk()->assertSee(Asset::sole()->photo);
        $this->assertDatabaseHas('asset_histories', ['action' => 'create']);
    }

    public function test_one_megabyte_limit_is_enforced_for_every_photo_even_without_the_editor(): void
    {
        $image = fn () => UploadedFile::fake()->image('photo.jpg')->size(1025);
        $this->post(route('assets.store'), $this->data() + ['photo' => $image()])->assertSessionHasErrors('photo');
        $this->assertDatabaseCount('assets', 0);
        $asset = $this->asset();
        $this->put(route('assets.update', $asset), $this->data() + ['photo' => $image()])->assertSessionHasErrors('photo');
        $this->post(route('tickets.public.store', $asset), ['photo' => $image()])->assertSessionHasErrors('photo');
        $this->post(route('approvals.store'), ['document' => $image()])->assertSessionHasErrors('document');
        $pair = ['photo_before' => $image(), 'photo_after' => $image()] + $this->maintenance();
        $this->post(route('assets.maintenance.store', $asset), $pair)->assertSessionHasErrors(['photo_before', 'photo_after']);
        $ticket = MaintenanceTicket::create(['asset_id' => $asset->id, 'reporter_name' => 'Pelapor', 'description' => 'Mati', 'status' => 'in_progress', 'assigned_to' => auth()->id()]);
        $this->post(route('tickets.updateStatus', $ticket), ['status' => 'completed'] + $pair)
            ->assertSessionHasErrors(['photo_before', 'photo_after']);
        $this->assertSame([], Storage::disk('public')->allFiles());
        $this->put(route('assets.update', $asset), $this->data() + ['photo' => UploadedFile::fake()->image('ok.jpg')->size(1024)])
            ->assertSessionHasNoErrors();
        $this->assertPhotoStored($asset->fresh()->photo);
    }

    public function test_pdf_approval_keeps_its_separate_limit(): void
    {
        $data = ['asset_id' => $this->asset()->id, 'type' => 'fraud', 'reason' => 'Unit tidak ditemukan di ruangan.'];
        $this->post(route('approvals.store'), $data + ['document' => UploadedFile::fake()->create('large.pdf', 5121, 'application/pdf')])
            ->assertSessionHasErrors('document');
        $this->post(route('approvals.store'), $data + ['document' => UploadedFile::fake()->create('ok.pdf', 5120, 'application/pdf')])
            ->assertSessionHasNoErrors();
        Storage::disk('public')->assertExists(AssetApproval::sole()->document_path);
    }

    public function test_edit_asset_saves_image_and_keeps_old_image_if_audit_fails(): void
    {
        $asset = $this->asset();
        Storage::disk('public')->put('assets/original.png', 'old-image');
        $asset->forceFill(['photo' => 'storage/assets/original.png'])->saveQuietly();
        Event::listen('eloquent.creating: '.AssetHistory::class, fn () => throw new \RuntimeException('Simulated audit failure'));
        $this->put(route('assets.update', $asset), $this->data() + ['photo' => UploadedFile::fake()->image('replacement.png')])
            ->assertStatus(500);
        $this->assertSame('storage/assets/original.png', $asset->fresh()->photo);
        $this->assertSame(['assets/original.png'], Storage::disk('public')->allFiles('assets'));
    }

    public function test_manual_maintenance_stores_both_images_and_can_be_read_from_asset(): void
    {
        $asset = $this->asset();
        $this->post(route('assets.maintenance.store', $asset), $this->maintenance())
            ->assertRedirect(route('assets.show', $asset).'#maintenance-notes')->assertSessionHas('success');
        $log = MaintenanceLog::sole();
        $this->assertPhotoStored($log->photo_before);
        $this->assertPhotoStored($log->photo_after);
        $this->assertSame('Diuji selama satu jam dan berfungsi.', $log->notes);
        $this->assertDatabaseHas('asset_histories', ['asset_id' => $asset->id, 'action' => 'maintenance']);
        $this->get(route('assets.show', $asset))->assertOk()->assertSee('Catatan perbaikan')
            ->assertSee('Adaptor tidak mengalirkan daya.')->assertSee('Kabel adaptor baru')->assertSee('Diuji selama satu jam dan berfungsi.')
            ->assertSee($log->photo_before)->assertSee($log->photo_after);
    }

    public function test_ticket_completion_stores_notes_images_and_shows_them_on_ticket_and_asset(): void
    {
        $asset = $this->asset();
        $ticket = MaintenanceTicket::create(['asset_id' => $asset->id, 'reporter_name' => 'Pelapor', 'description' => 'Mati', 'status' => 'in_progress', 'assigned_to' => auth()->id()]);
        $this->post(route('tickets.updateStatus', $ticket), ['status' => 'completed', 'comment' => 'Perbaikan teruji selesai.'] + $this->maintenance())
            ->assertRedirect(route('tickets.show', $ticket).'#maintenance-notes');
        $log = MaintenanceLog::sole();
        $this->assertPhotoStored($log->photo_before);
        $this->assertPhotoStored($log->photo_after);
        $this->assertSame('Perbaikan teruji selesai.', $log->notes);
        $this->assertSame('completed', $ticket->fresh()->status);
        $this->get(route('tickets.show', $ticket))->assertOk()->assertSee('Mengganti kabel adaptor.')->assertSee('Perbaikan teruji selesai.');
        $this->get(route('assets.show', $asset))->assertOk()->assertSee('Mengganti kabel adaptor.');
        $this->post(route('tickets.updateStatus', $ticket), ['status' => 'completed'])->assertRedirect();
        $this->assertDatabaseCount('maintenance_logs', 1);
    }

    public function test_maintenance_failure_rolls_back_log_and_removes_all_new_photos(): void
    {
        $asset = $this->asset();
        Event::listen('eloquent.creating: '.AssetHistory::class, fn () => throw new \RuntimeException('Simulated maintenance audit failure'));
        $this->post(route('assets.maintenance.store', $asset), $this->maintenance())->assertStatus(500);
        $this->assertDatabaseCount('maintenance_logs', 0);
        $this->assertSame([], Storage::disk('public')->allFiles('maintenance'));
    }

    public function test_ticket_history_failure_rolls_back_completion_log_asset_and_images(): void
    {
        $asset = $this->asset();
        $ticket = MaintenanceTicket::create(['asset_id' => $asset->id, 'reporter_name' => 'Pelapor', 'description' => 'Mati', 'status' => 'in_progress', 'assigned_to' => auth()->id()]);
        Event::listen('eloquent.creating: '.TicketHistory::class, fn () => throw new \RuntimeException('Simulated ticket history failure'));
        $this->post(route('tickets.updateStatus', $ticket), ['status' => 'completed'] + $this->maintenance())->assertStatus(500);
        $this->assertSame('in_progress', $ticket->fresh()->status);
        $this->assertSame('digunakan', $asset->fresh()->status);
        $this->assertDatabaseCount('maintenance_logs', 0);
        $this->assertSame([], Storage::disk('public')->allFiles('maintenance'));
    }

    public function test_approval_form_saves_image_on_the_same_disk(): void
    {
        $asset = $this->asset();
        $this->post(route('approvals.store'), [
            'asset_id' => $asset->id, 'type' => 'fraud', 'reason' => 'Aset tidak ditemukan setelah pemeriksaan.',
            'document' => UploadedFile::fake()->image('evidence.png'),
        ])->assertRedirect()->assertSessionHas('success');
        $approval = AssetApproval::sole();
        Storage::disk('public')->assertExists($approval->document_path);
        $this->assertSame('pending_fraud_approval', $asset->fresh()->status);
    }

    public function test_invalid_approval_upload_keeps_reason_and_reopens_the_correct_form(): void
    {
        $asset = $this->asset();
        $reason = 'Bukti pengajuan tetap tersedia setelah gagal unggah.';
        $this->from(route('assets.show', $asset))->post(route('approvals.store'), [
            '_form' => 'asset_approval', 'asset_id' => $asset->id, 'type' => 'fraud', 'reason' => $reason,
            'document' => UploadedFile::fake()->create('invalid.exe', 10, 'application/octet-stream'),
        ])->assertRedirect(route('assets.show', $asset))->assertSessionHasErrors('document');
        $this->get(route('assets.show', $asset))->assertOk()->assertSee($reason)
            ->assertSee('Pilih kembali berkas untuk mencoba lagi.')
            ->assertSee('openApprovalModal(', false)->assertDontSee('function () { openManualMaintenanceModal(); }', false);
        $this->assertDatabaseCount('asset_approvals', 0);
        $this->assertSame([], Storage::disk('public')->allFiles('approvals'));
    }

    public function test_maintenance_on_write_off_is_saved_and_status_is_only_proposed(): void
    {
        $asset = $this->asset();
        Asset::whereKey($asset->id)->update(['status' => 'write_off']);
        $this->post(route('assets.maintenance.store', $asset), ['change_status_to_standby' => '1'] + $this->maintenance())
            ->assertRedirect()->assertSessionHas('success');
        $this->assertDatabaseCount('maintenance_logs', 1);
        $this->assertSame('write_off', $asset->fresh()->status);
        $this->assertSame('standby', AssetApproval::sole()->requested_status);
    }

    public function test_maintenance_checkbox_zero_does_not_change_asset_status(): void
    {
        $asset = $this->asset();
        $this->post(route('assets.maintenance.store', $asset), ['change_status_to_standby' => '0'] + $this->maintenance())->assertRedirect();
        $this->assertSame('digunakan', $asset->fresh()->status);
    }

    public function test_guests_cannot_read_private_maintenance_details(): void
    {
        $asset = $this->asset();
        $this->post(route('assets.maintenance.store', $asset), $this->maintenance())->assertRedirect();
        auth()->logout();
        $this->get(route('assets.show', $asset))->assertOk()->assertDontSee('Adaptor tidak mengalirkan daya.');
    }

    public function test_ticket_can_be_completed_when_optional_comment_is_not_sent(): void
    {
        $asset = $this->asset();
        $ticket = MaintenanceTicket::create(['asset_id' => $asset->id, 'reporter_name' => 'Pelapor', 'description' => 'Mati', 'status' => 'in_progress', 'assigned_to' => auth()->id()]);
        $this->post(route('tickets.updateStatus', $ticket), ['status' => 'completed'] + $this->maintenance())->assertRedirect();
        $this->assertSame('completed', $ticket->fresh()->status);
        $this->assertDatabaseCount('maintenance_logs', 1);
        $this->assertNull(MaintenanceLog::sole()->notes);
    }

    public function test_second_photo_failure_cleans_first_photo_and_keeps_form_data(): void
    {
        $asset = $this->asset();
        $realDisk = Storage::disk('public');
        $disk = \Mockery::mock(FilesystemAdapter::class);
        $calls = 0;
        $disk->shouldReceive('putFile')->twice()->andReturnUsing(function ($folder, $file) use ($realDisk, &$calls) {
            return ++$calls === 1 ? $realDisk->putFile($folder, $file) : false;
        });
        $disk->shouldReceive('delete')->once()->andReturnUsing(fn ($path) => $realDisk->delete($path));
        Storage::shouldReceive('disk')->with('public')->andReturn($disk);
        $this->from(route('assets.show', $asset))->post(route('assets.maintenance.store', $asset), $this->maintenance())
            ->assertRedirect(route('assets.show', $asset))->assertSessionHasErrors('photo_after')
            ->assertSessionHasInput('diagnosis', 'Adaptor tidak mengalirkan daya.');
        $this->assertDatabaseCount('maintenance_logs', 0);
        $this->assertSame([], $realDisk->allFiles('maintenance'));
    }

    public function test_invalid_maintenance_image_reopens_logbook_and_preserves_diagnosis(): void
    {
        $asset = $this->asset();
        $data = $this->maintenance();
        $data['_form'] = 'maintenance_log';
        $data['photo_before'] = UploadedFile::fake()->create('bad.png', 10, 'text/plain');
        $this->from(route('assets.show', $asset))->post(route('assets.maintenance.store', $asset), $data)
            ->assertRedirect(route('assets.show', $asset))->assertSessionHasErrors('photo_before');
        $this->get(route('assets.show', $asset))->assertOk()->assertSee($data['diagnosis'])
            ->assertSee('function () { openManualMaintenanceModal(); }', false);
        $this->assertDatabaseCount('maintenance_logs', 0);
    }
}
