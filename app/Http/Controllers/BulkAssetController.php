<?php

namespace App\Http\Controllers;

use App\Models\Asset;
use App\Models\AssetHistory;
use App\Support\AssetForm;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class BulkAssetController extends Controller
{
    /**
     * Show the bulk asset creation form.
     */
    public function create(Request $request)
    {
        return view('admin.bulk.create', AssetForm::options() + ['statuses' => $this->statuses($request)]);
    }

    private function statuses(Request $request): array
    {
        $statuses = Asset::STATUS_LABELS;
        if (! $request->user()->isAdmin()) {
            unset($statuses['fraud'], $statuses['write_off']);
        }

        return $statuses;
    }

    private function rules(Request $request): array
    {
        return [
            'name' => 'required|string|max:150',
            'category' => 'required|string|max:100',
            'brand' => 'required_unless:category,PC Desktop|nullable|string|max:100',
            'model' => 'required_unless:category,PC Desktop|nullable|string|max:100',
            'count' => 'required|integer|min:1|max:100',
            'building' => 'required|string|max:100',
            'floor' => 'required|string|max:50',
            'room' => 'required|string|max:100',
            ...AssetForm::detailRules(),
            'status' => ['required', Rule::in(array_keys($this->statuses($request)))],
            'current_user' => 'nullable|string|max:100',
        ];
    }

    /**
     * Preview the bulk assets before storing them.
     */
    public function preview(Request $request)
    {
        AssetForm::prepare($request);
        $validated = $request->validate($this->rules($request), AssetForm::messages());

        $previewItems = [];
        for ($i = 0; $i < (int) $validated['count']; $i++) {
            $previewItems[] = ['asset_id' => Asset::nextInventoryCode($i)];
        }

        return view('admin.bulk.preview', compact('validated', 'previewItems'));
    }

    /**
     * Store the bulk assets in database.
     */
    public function store(Request $request)
    {
        AssetForm::prepare($request);
        $validated = $request->validate([
            ...$this->rules($request),

            'gov_codes' => 'required|array|list|size:'.(int) $request->input('count'),
            'gov_codes.*' => 'required|string|distinct|unique:assets,government_inventory_number|max:100',
            'serials' => 'nullable|array',
            'serials.*' => 'nullable|string|distinct|unique:assets,serial_number|max:100',
        ], AssetForm::messages());

        $createdIds = \DB::transaction(function () use ($validated) {
            $count = (int) $validated['count'];
            $ids = [];
            // Serialize existing sequences during a bulk transaction.
            Asset::where('asset_id', 'like', 'TIPNP-'.now()->year.'-%')->lockForUpdate()->get(['id']);

            for ($i = 0; $i < $count; $i++) {
                $asset = Asset::create([
                    'name' => $validated['name'],
                    'category' => $validated['category'],
                    'brand' => $validated['brand'] ?? null,
                    'model' => $validated['model'] ?? null,
                    'building' => $validated['building'],
                    'floor' => $validated['floor'],
                    'room' => $validated['room'],
                    'year' => $validated['year'],
                    'status' => $validated['status'],
                    'specification' => $validated['specification'] ?? null,
                    'government_inventory_number' => $validated['gov_codes'][$i],
                    'serial_number' => $validated['serials'][$i] ?? null,
                    'current_user' => $validated['current_user'] ?? null,
                ]);

                $ids[] = $asset->id;

                // Record History log
                AssetHistory::create([
                    'asset_id' => $asset->id,
                    'asset_name' => $asset->name,
                    'action' => 'create',
                    ...AssetHistory::currentActor(),
                    'new_values' => $asset->toArray(),
                ]);
            }

            return $ids;
        });

        return redirect()->route('admin.assets.bulk.success')
            ->with('bulk_created_ids', $createdIds);
    }

    /**
     * Show success summary page for bulk creation.
     */
    public function success()
    {
        $ids = session('bulk_created_ids');
        if (empty($ids) || ! is_array($ids)) {
            return redirect()->route('admin.assets.bulk.create')
                ->with('error', 'Tidak ada data aset baru yang ditemukan dalam sesi ini.');
        }

        $assets = Asset::whereIn('id', $ids)->get();

        return view('admin.bulk.success', compact('assets'));
    }
}
