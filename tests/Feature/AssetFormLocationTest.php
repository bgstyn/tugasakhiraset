<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\Location;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AssetFormLocationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 12, 5));
        $this->actingAs(User::factory()->create(['role' => 'administrator', 'position' => null, 'location' => null]));
        Location::create(['kode_ruangan' => 'TEST310', 'nama_ruangan' => 'Laboratorium Jaringan', 'lantai' => 3]);
    }

    private function data(array $overrides = []): array
    {
        return array_replace([
            'name' => 'Monitor', 'government_inventory_number' => 'INV-LOC-001',
            'category' => 'Monitor', 'brand' => 'LG', 'model' => '24MK',
            'year' => 2020, 'building' => 'Gedung TI', 'room' => 'TEST310', 'status' => 'digunakan',
        ], $overrides);
    }

    public function test_create_uses_master_floor_without_javascript_and_registration_year(): void
    {
        $this->post(route('assets.store'), $this->data())->assertRedirect(route('assets.index'))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('assets', ['room' => 'TEST310', 'floor' => '3', 'year' => 2020, 'asset_id' => 'TIPNP-2026-0001']);
        $this->post(route('assets.generate-code'), ['year' => 2001])->assertOk()->assertJsonPath('asset_id', 'TIPNP-2026-0002');
    }

    public function test_submitted_floor_is_ignored_and_unknown_room_is_rejected(): void
    {
        $this->post(route('assets.store'), $this->data(['floor' => '99']))->assertSessionHasNoErrors();
        $this->assertSame('3', Asset::sole()->floor);
        $this->post(route('assets.store'), $this->data(['room' => 'Tidak ada', 'government_inventory_number' => 'INV-002']))->assertSessionHasErrors('room');
        $this->assertDatabaseCount('assets', 1);
    }

    public function test_edit_keeps_selected_location_even_when_status_changes_and_keeps_old_id(): void
    {
        $asset = Asset::create($this->data(['floor' => '3', 'asset_id' => 'TIPNP-2020-0007']));
        $url = $asset->publicQrUrl();
        $this->put(route('assets.update', $asset), $this->data(['status' => 'rusak', 'year' => 2021, 'floor' => '9']))->assertSessionHasNoErrors();
        $asset->refresh();
        $this->assertSame('TEST310', $asset->room);
        $this->assertSame('3', $asset->floor);
        $this->assertSame('rusak', $asset->status);
        $this->assertSame('TIPNP-2020-0007', $asset->asset_id);
        $this->assertSame($url, $asset->publicQrUrl());
    }

    public function test_legacy_room_can_be_kept_but_not_assigned_to_new_assets(): void
    {
        $asset = Asset::create($this->data(['floor' => '2', 'room' => 'Gudang lama', 'category' => 'Kategori lama']));
        $this->get(route('assets.edit', $asset))->assertOk()->assertSee('lokasi saat ini')->assertSee('Kategori lama');
        $this->put(route('assets.update', $asset), $this->data(['room' => 'Gudang lama', 'floor' => '99']))->assertSessionHasNoErrors();
        $this->assertSame('2', $asset->fresh()->floor);
        $this->post(route('assets.store'), $this->data(['room' => 'Gudang lama']))->assertSessionHasErrors('room');
    }

    public function test_bulk_preview_and_store_recheck_master_floor_and_registration_year(): void
    {
        $data = $this->data(['count' => 2, 'floor' => '99']);
        $this->post(route('admin.assets.bulk.preview'), $data)->assertOk()
            ->assertViewHas('validated', fn ($data) => $data['floor'] === '3')
            ->assertViewHas('previewItems', fn ($items) => $items[0]['asset_id'] === 'TIPNP-2026-0001' && $items[1]['asset_id'] === 'TIPNP-2026-0002');
        // A preview does not reserve a code, and midnight/year changes use the actual save date.
        $this->travelTo(now()->setDate(2027, 1, 1));
        Location::where('kode_ruangan', 'TEST310')->firstOrFail()->update(['lantai' => 4]);
        $this->post(route('admin.assets.bulk.store'), $data + ['gov_codes' => ['BULK-001', 'BULK-002']])
            ->assertRedirect(route('admin.assets.bulk.success'))->assertSessionHasNoErrors();
        $this->assertSame(['TIPNP-2027-0001', 'TIPNP-2027-0002'], Asset::orderBy('id')->pluck('asset_id')->all());
        $this->assertSame(['4', '4'], Asset::pluck('floor')->all());
    }

    public function test_sequence_handles_more_than_four_digits(): void
    {
        Asset::create($this->data(['asset_id' => 'TIPNP-2026-9999', 'floor' => '3']));
        Asset::create($this->data(['asset_id' => 'TIPNP-2026-10000', 'floor' => '3', 'government_inventory_number' => 'INV-B']));
        $this->assertSame('TIPNP-2026-10001', Asset::nextInventoryCode());
    }

    public function test_used_location_cannot_be_deleted_and_form_has_real_options(): void
    {
        Asset::create($this->data(['floor' => '3']));
        $this->get(route('assets.create'))->assertOk()->assertSee('data-asset-room', false)->assertSee('Laboratorium Jaringan')->assertSee('asset-custodians');
        $location = Location::where('kode_ruangan', 'TEST310')->firstOrFail();
        $this->delete(route('locations.destroy', $location))->assertSessionHas('error');
        $this->assertDatabaseHas('locations', ['id' => $location->id]);
    }
}
