<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\MaintenanceTicket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MaintenanceStatusSyncTest extends TestCase
{
    use RefreshDatabase;

    private function asset(string $status = 'digunakan'): Asset
    {
        return Asset::create([
            'name' => 'Aset perbaikan', 'government_inventory_number' => fake()->unique()->uuid(),
            'year' => 2020, 'status' => $status, 'category' => 'Monitor',
            'building' => 'Gedung TI', 'floor' => '3', 'room' => 'E310',
        ]);
    }

    private function ticket(Asset $asset, string $status, User $technician): MaintenanceTicket
    {
        return MaintenanceTicket::create([
            'asset_id' => $asset->id, 'reporter_name' => 'Pelapor', 'description' => 'Tidak menyala',
            'status' => $status, 'priority' => 'medium', 'assigned_to' => $technician->id,
        ]);
    }

    public function test_ticket_progress_updates_asset_and_dashboard_without_duplicate_status_history(): void
    {
        $technician = User::factory()->create(['role' => 'teknisi']);
        $asset = $this->asset();
        $ticket = $this->ticket($asset, 'assigned', $technician);
        foreach (['in_progress', 'waiting_sparepart'] as $progress) {
            $this->actingAs($technician)->post(route('tickets.updateStatus', $ticket), ['status' => $progress])->assertSessionHasNoErrors();
            $this->assertSame('maintenance', $asset->fresh()->status);
            $this->assertSame('E310', $asset->fresh()->room);
            $this->get(route('dashboard'))->assertOk()->assertViewHas('stats', fn ($stats) => $stats['maintenance'] === 1 && $stats['digunakan'] === 0)
                ->assertViewHas('statusChart', fn ($chart) => $chart->firstWhere('key', 'maintenance')['value'] === 1);
        }
        $this->assertSame(1, $asset->histories()->where('action', 'status_change')->count());
    }

    public function test_completion_keeps_asset_under_repair_until_the_last_working_ticket_finishes(): void
    {
        $technician = User::factory()->create(['role' => 'teknisi']);
        $asset = $this->asset('maintenance');
        $first = $this->ticket($asset, 'in_progress', $technician);
        $last = $this->ticket($asset, 'waiting_sparepart', $technician);
        $completion = [
            'status' => 'completed', 'diagnosis' => 'Kabel putus', 'cause' => 'Usia pakai',
            'action_taken' => 'Mengganti kabel', 'maintenance_date' => now()->toDateString(),
        ];
        $this->actingAs($technician)->post(route('tickets.updateStatus', $first), $completion)->assertSessionHasNoErrors()->assertSessionHas('info');
        $this->assertSame('maintenance', $asset->fresh()->status);
        $this->post(route('tickets.updateStatus', $last), $completion)->assertSessionHasNoErrors();
        $this->assertSame('standby', $asset->fresh()->status);
    }

    public function test_preview_and_apply_repair_legacy_records_once_without_changing_archived_or_unstarted_assets(): void
    {
        $technician = User::factory()->create(['role' => 'teknisi']);
        $repair = $this->asset('rusak');
        $this->ticket($repair, 'in_progress', $technician);
        $this->ticket($repair, 'waiting_sparepart', $technician);
        $untouched = [];
        foreach (['write_off', 'fraud', 'pending_write_off_approval'] as $state) {
            $asset = $this->asset($state);
            $this->ticket($asset, 'in_progress', $technician);
            $untouched[] = $asset;
        }
        $unstarted = $this->asset('digunakan');
        $this->ticket($unstarted, 'assigned', $technician);
        $this->artisan('assets:sync-maintenance')->expectsOutput('Would update: 1')->assertSuccessful();
        $this->assertSame('rusak', $repair->fresh()->status);
        $this->artisan('assets:sync-maintenance --apply')->expectsOutput('Updated: 1')->assertSuccessful();
        $this->artisan('assets:sync-maintenance --apply')->expectsOutput('Updated: 0')->assertSuccessful();
        $this->assertSame('maintenance', $repair->fresh()->status);
        $this->assertSame(1, $repair->histories()->where('action', 'status_change')->count());
        foreach ($untouched as $asset) {
            $this->assertSame($asset->status, $asset->fresh()->status);
        }
        $this->assertSame('digunakan', $unstarted->fresh()->status);
    }

    public function test_starting_work_does_not_bypass_write_off_status_approval(): void
    {
        $technician = User::factory()->create(['role' => 'teknisi']);
        $asset = $this->asset('write_off');
        $ticket = $this->ticket($asset, 'assigned', $technician);
        $this->actingAs($technician)->post(route('tickets.updateStatus', $ticket), ['status' => 'in_progress'])->assertSessionHasNoErrors();
        $this->assertSame('write_off', $asset->fresh()->status);
    }
}
