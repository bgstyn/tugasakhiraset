<?php

namespace App\Http\Controllers;

use App\Models\Asset;
use App\Models\AssetHistory;
use App\Models\Location;
use App\Models\ReplacementRequest;
use App\Services\AssetExcelExport;
use App\Services\AssetQrCode;
use App\Services\AssetStatusApproval;
use App\Services\PublicUploads;
use App\Services\ScanCheckHistory;
use App\Support\AssetForm;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AssetController extends Controller
{
    /**
     * Display a listing of the assets with search and status filter.
     */
    public function index(Request $request)
    {
        $assets = $this->assetListQuery($request)->paginate(10)->withQueryString();
        $locations = Location::orderBy('lantai')->orderBy('kode_ruangan')->get();

        return view('assets.index', compact('assets', 'locations'));
    }

    private function assetListQuery(Request $request): Builder
    {
        $query = Asset::query();

        // Search by name, asset_id, government_inventory_number, current_user, brand, model, category, serial_number
        if ($request->filled('search')) {
            $search = $request->input('search');
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('asset_id', 'like', "%{$search}%")
                    ->orWhere('government_inventory_number', 'like', "%{$search}%")
                    ->orWhere('current_user', 'like', "%{$search}%")
                    ->orWhere('brand', 'like', "%{$search}%")
                    ->orWhere('model', 'like', "%{$search}%")
                    ->orWhere('category', 'like', "%{$search}%")
                    ->orWhere('serial_number', 'like', "%{$search}%")
                    ->orWhere('rfid_uid', 'like', "%{$search}%");
            });
        }

        // Filter by status
        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        // Filter by location (mapped from locations table)
        if ($request->filled('location_id')) {
            $loc = Location::find($request->input('location_id'));
            if ($loc) {
                $query->where('room', $loc->kode_ruangan)
                    ->where('floor', $loc->lantai);
            }
        }

        // Apply Quick Filter
        if ($request->filled('quick_filter')) {
            $filter = $request->input('quick_filter');
            switch ($filter) {
                case 'hari_ini':
                    $query->whereDate('created_at', Carbon::today());
                    break;
                case '7_hari':
                    $query->where('created_at', '>=', Carbon::now()->subDays(7));
                    break;
                case '30_hari':
                    $query->where('created_at', '>=', Carbon::now()->subDays(30));
                    break;
                case 'no_rfid':
                    $query->where(function ($q) {
                        $q->whereNull('rfid_uid')->orWhere('rfid_uid', '');
                    });
                    break;
                case 'pending_approval':
                    $query->whereIn('status', ['pending_fraud_approval', 'pending_write_off_approval']);
                    break;
                case 'pending_fraud':
                    $query->where('status', 'pending_fraud_approval');
                    break;
                case 'pending_write_off':
                    $query->where('status', 'pending_write_off_approval');
                    break;
            }
        }

        // Apply Sorting
        $sortBy = $request->input('sort_by', 'terbaru');
        if ($request->input('quick_filter') === 'terbaru') {
            $sortBy = 'terbaru';
        }

        switch ($sortBy) {
            case 'terlama':
                $query->orderBy('created_at', 'asc');
                break;
            case 'nama_asc':
                $query->orderBy('name', 'asc');
                break;
            case 'nama_desc':
                $query->orderBy('name', 'desc');
                break;
            case 'inv_code':
                $query->orderBy('asset_id', 'asc');
                break;
            case 'status':
                $query->orderBy('status', 'asc');
                break;
            case 'terbaru':
            default:
                $query->orderBy('created_at', 'desc');
                break;
        }

        return $query->orderBy('id', 'desc');
    }

    /**
     * Show the form for creating a new asset.
     */
    public function create()
    {
        return view('assets.create', AssetForm::options());
    }

    /**
     * Preview the next registration code without reserving it.
     */
    public function generateCodeAsset()
    {
        return response()->json(['asset_id' => Asset::nextInventoryCode()]);
    }

    public function store(Request $request, PublicUploads $uploads)
    {
        AssetForm::resolveLocation($request);
        $validated = $request->validate([
            'name' => 'required|string|max:150',
            'government_inventory_number' => 'required|string|unique:assets,government_inventory_number|max:100',
            'serial_number' => 'nullable|string|unique:assets,serial_number|max:100',
            'year' => 'required|integer|min:2000|max:'.(date('Y') + 50),
            'building' => 'required|string|max:100',
            'floor' => 'required|string|max:50',
            'room' => 'required|string|max:100',
            'current_user' => 'nullable|string|max:100',
            'status' => 'required|in:standby,digunakan,maintenance,rusak,fraud,write_off',
            'category' => 'required|string|max:100',
            'brand' => 'required_unless:category,PC Desktop|nullable|string|max:100',
            'model' => 'required_unless:category,PC Desktop|nullable|string|max:100',
            'specification' => 'nullable|string',
            'photo' => PublicUploads::IMAGE_RULE,
        ], PublicUploads::messages(['photo']));

        $asset = $uploads->transaction(function (PublicUploads $files) use ($request, $validated) {
            $data = $validated;
            unset($data['photo']);
            if ($request->hasFile('photo')) {
                $data['photo'] = 'storage/'.$files->store($request->file('photo'), 'assets', 'photo');
            }
            $asset = Asset::create($data);
            AssetHistory::create([
                'asset_id' => $asset->id, 'asset_name' => $asset->name, 'action' => 'create',
                ...AssetHistory::currentActor(), 'new_values' => $data,
            ]);

            return $asset;
        });

        return redirect()->route('assets.index')
            ->with('success', 'Aset baru berhasil ditambahkan!')
            ->with('newly_created_id', $asset->id)
            ->with('newly_created_name', $asset->name);
    }

    /**
     * Display the specified asset.
     */
    public function show(Asset $asset)
    {
        // Get history logs for this specific asset
        $histories = $asset->histories()->orderBy('created_at', 'desc')->get();
        // Get approval history for this asset
        $approvals = $asset->approvals()->orderBy('created_at', 'desc')->get();
        // Get bundles this asset belongs to
        $asset->load('bundles.location');
        $replacementRequest = auth()->check()
            ? ReplacementRequest::where('asset_id', $asset->id)->latest()->latest('id')->first()
            : null;
        $pendingReplacement = $replacementRequest?->status === 'pending' ? $replacementRequest : null;
        $maintenanceLogs = auth()->check()
            ? $asset->maintenanceLogs()->with(['technician', 'ticket'])->orderByDesc('maintenance_date')->orderByDesc('id')->paginate(10, ['*'], 'maintenance_page')
            : collect();

        return view('assets.show', compact('asset', 'histories', 'approvals', 'pendingReplacement', 'replacementRequest', 'maintenanceLogs'));
    }

    /**
     * Show the form for editing the specified asset.
     */
    public function edit(Asset $asset)
    {
        $pendingStatusApproval = $asset->approvals()->where('status', 'pending')->first();

        return view('assets.edit', AssetForm::options() + compact('asset', 'pendingStatusApproval'));
    }

    /**
     * Update the specified asset in storage.
     */
    public function update(Request $request, Asset $asset, AssetStatusApproval $approvals, PublicUploads $uploads)
    {
        AssetForm::resolveLocation($request, $asset);
        $validated = $request->validate([
            'name' => 'required|string|max:150',
            'government_inventory_number' => 'required|string|unique:assets,government_inventory_number,'.$asset->id.'|max:100',
            'serial_number' => 'nullable|string|unique:assets,serial_number,'.$asset->id.'|max:100',
            'year' => 'required|integer|min:2000|max:'.(date('Y') + 50),
            'building' => 'required|string|max:100',
            'floor' => 'required|string|max:50',
            'room' => 'required|string|max:100',
            'current_user' => 'nullable|string|max:100',
            'status' => ['required', Rule::in(array_unique([...array_keys(Asset::STATUS_LABELS), $asset->status]))],
            'status_reason' => 'nullable|string|min:10|max:1000',
            'category' => 'required|string|max:100',
            'brand' => 'required_unless:category,PC Desktop|nullable|string|max:100',
            'model' => 'required_unless:category,PC Desktop|nullable|string|max:100',
            'specification' => 'nullable|string',
            'photo' => PublicUploads::IMAGE_RULE,
        ], PublicUploads::messages(['photo']));

        $approval = $uploads->transaction(function (PublicUploads $files) use ($asset, $request, $validated, $approvals) {
            $asset = Asset::query()->lockForUpdate()->findOrFail($asset->id);
            $target = $validated['status'];
            if (str_starts_with($asset->status, 'pending_') && $target !== $asset->status) {
                throw ValidationException::withMessages(['status' => 'Selesaikan pengajuan yang sedang menunggu persetujuan terlebih dahulu.']);
            }
            $needsApproval = $asset->requiresStatusApproval($target);
            if ($needsApproval) {
                $request->validate(['status_reason' => 'required|string|min:10|max:1000'], [
                    'status_reason.required' => 'Isi alasan pengajuan perubahan status.',
                    'status_reason.min' => 'Alasan perubahan status minimal 10 karakter.',
                ]);
            }
            $asset->validateStatusTransition($needsApproval ? $asset->status : $target);
            $changes = Arr::except($validated, ['status_reason', 'photo']);
            $changes['status'] = $needsApproval ? $asset->status : $target;
            if ($request->hasFile('photo')) {
                $changes['photo'] = 'storage/'.$files->store($request->file('photo'), 'assets', 'photo');
            }
            $oldValues = $asset->only(array_keys($changes));
            $asset->preserveLocationOnStatusChange = true;
            $asset->update($changes);
            AssetHistory::create([
                'asset_id' => $asset->id, 'asset_name' => $asset->name, 'action' => 'update',
                ...AssetHistory::currentActor(), 'old_values' => $oldValues, 'new_values' => $changes,
            ]);

            return $needsApproval ? $approvals->request($asset, $target, $validated['status_reason']) : null;
        });

        return redirect()->route('assets.show', $asset->id)->with('success', $approval
            ? 'Data aset diperbarui. Pengajuan status menunggu persetujuan Administrator.'
            : 'Data aset berhasil diperbarui!');
    }

    /**
     * Quick status update for an asset.
     * Fraud and Write Off by non-admin users go through the approval flow.
     */
    public function updateStatus(Request $request, Asset $asset, AssetStatusApproval $approvals)
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in(array_unique([...array_keys(Asset::STATUS_LABELS), $asset->status]))],
        ]);

        return DB::transaction(function () use ($request, $asset, $validated, $approvals) {
            $asset = Asset::query()->lockForUpdate()->findOrFail($asset->id);
            $target = $validated['status'];
            if (str_starts_with($asset->status, 'pending_') && $target !== $asset->status) {
                throw ValidationException::withMessages(['status' => 'Selesaikan pengajuan yang sedang menunggu persetujuan terlebih dahulu.']);
            }
            if ($asset->requiresStatusApproval($target)) {
                if ($asset->status !== 'write_off') {
                    return back()->with('need_approval', $target);
                }
                $reason = $request->validate(['status_reason' => 'required|string|min:10|max:1000'], [
                    'status_reason.required' => 'Isi alasan pengajuan perubahan status.',
                ]);
                $approvals->request($asset, $target, $reason['status_reason']);

                return back()->with('success', 'Pengajuan status menunggu persetujuan Administrator. Status aset belum berubah.');
            }
            $asset->validateStatusTransition($target);
            $previous = $asset->status;
            $asset->update(['status' => $target]);
            AssetHistory::create([
                'asset_id' => $asset->id, 'asset_name' => $asset->name, 'action' => 'update',
                ...AssetHistory::currentActor(), 'old_values' => ['status' => $previous], 'new_values' => ['status' => $target],
            ]);

            return back()->with('success', 'Status aset berhasil diubah menjadi '.(Asset::STATUS_LABELS[$target] ?? $target).'!');
        });
    }

    /**
     * Remove the specified asset from storage.
     */
    public function destroy(Asset $asset)
    {
        $deleted = DB::transaction(function () use ($asset) {
            $asset = Asset::query()->lockForUpdate()->findOrFail($asset->id);
            if ($asset->status === 'write_off') {
                return false;
            }
            $oldValues = $asset->only([
                'name', 'asset_id', 'government_inventory_number', 'serial_number', 'year', 'building', 'floor', 'room', 'current_user', 'status',
                'category', 'brand', 'model', 'specification',
            ]);
            $assetName = $asset->name;
            $asset->delete();
            $staff = session('staff_it', []);
            AssetHistory::create([
                'asset_id' => null,
                'asset_name' => $assetName,
                'action' => 'delete',
                'changed_by_name' => $staff['name'] ?? auth()->user()->name,
                'changed_by_position' => $staff['position'] ?? auth()->user()->position ?? auth()->user()->role ?? 'Staf',
                'changed_by_location' => $staff['location'] ?? auth()->user()->location ?? '-',
                'old_values' => $oldValues,
            ]);

            return true;
        });
        if (! $deleted) {
            return back()->with('error', 'Aset Write Off merupakan arsip permanen dan tidak dapat dihapus.');
        }

        return redirect()->route('assets.index')->with('success', 'Aset berhasil dihapus dari sistem!');
    }

    /**
     * Show QR Code camera scanner page.
     */
    public function scan(Request $request)
    {
        return view($request->query('mode') === 'rfid' ? 'assets.rfid.validate' : 'assets.scan');
    }

    /**
     * Look up an asset by scanned QR Code / barcode / asset_id / RFID from the web scanner.
     */
    public function lookupAsset(Request $request)
    {
        $code = $request->input('code') ?: $request->input('asset_id') ?: $request->input('code_asset') ?: $request->input('rfid_uid');

        if (! $code) {
            return response()->json([
                'success' => false,
                'message' => 'Kode aset tidak boleh kosong.',
            ], 400);
        }

        $cleanCode = trim($code);
        if (str_contains($cleanCode, '/a/')) {
            $parts = explode('/a/', $cleanCode);
            $cleanCode = end($parts);
        } elseif (str_contains($cleanCode, '/assets/code/')) {
            $parts = explode('/assets/code/', $cleanCode);
            $cleanCode = end($parts);
        } elseif (str_contains($cleanCode, '/assets/')) {
            $parts = explode('/assets/', $cleanCode);
            $cleanCode = end($parts);
        }
        $cleanCode = rawurldecode(strtok($cleanCode, '?#') ?: '');

        // Look up by asset_id, rfid_uid, serial_number, or government_inventory_number
        $legacyId = preg_match('~^https?://[^/]+/assets/(\d+)/?(?:[?#].*)?$~', $code, $matches)
            ? (int) $matches[1] : null;
        $asset = Asset::when($legacyId, fn ($query) => $query->whereKey($legacyId))
            ->when(! $legacyId, fn ($query) => $query->where('asset_id', $cleanCode)
                ->orWhere('asset_id', $code)
                ->orWhere('rfid_uid', $code)
                ->orWhere('serial_number', $cleanCode)
                ->orWhere('government_inventory_number', $cleanCode))
            ->first();

        if (! $asset) {
            return response()->json([
                'success' => false,
                'message' => "Aset '{$cleanCode}' tidak ditemukan dalam database.",
            ], 404);
        }

        $response = [
            'success' => true,
            'message' => 'Aset berhasil ditemukan!',
            'data' => [
                'id' => $asset->id,
                'name' => $asset->name,
                'asset_id' => $asset->asset_id,
                'rfid_uid' => $asset->rfid_uid,
                'status' => $asset->status,
                'building' => $asset->building ?? '-',
                'floor' => $asset->floor ?? '-',
                'room' => $asset->room ?? '-',
                'location' => $asset->room ?? '-',
                'current_user' => $asset->current_user ?? '-',
                'url' => route('assets.show', $asset->id),
            ],
            'redirect_url' => route('assets.show', $asset->id),
        ];
        $response['history'] = app(ScanCheckHistory::class)->record(
            $response['data'], filled($asset->rfid_uid) && $asset->rfid_uid === $code ? 'rfid' : 'qr'
        );

        return response()->json($response);
    }

    /**
     * Display the global change history logs.
     */
    public function history()
    {
        $histories = AssetHistory::orderBy('created_at', 'desc')->paginate(15);

        return view('assets.history', compact('histories'));
    }

    /** Export the complete filtered list, independently of pagination. */
    public function export(Request $request, AssetExcelExport $exporter)
    {
        $path = tempnam(sys_get_temp_dir(), 'asset-xlsx-');
        if ($path === false) {
            throw new \RuntimeException('Tidak dapat membuat file Excel sementara.');
        }
        try {
            $exporter->write($this->assetListQuery($request), $path);
        } catch (\Throwable $exception) {
            @unlink($path);
            throw $exception;
        }

        return response()->download($path, 'inventaris-ti-'.now()->format('Y-m-d-His').'.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ])->deleteFileAfterSend(true);
    }

    public function qrImage(Asset $asset, string $format, AssetQrCode $qrCode)
    {
        $image = $qrCode->render($asset, $format);

        return response($image->getString(), 200, [
            'Content-Type' => $image->getMimeType(),
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function showByCode($asset_id)
    {
        $asset = Asset::where('asset_id', $asset_id)->firstOrFail();

        if (auth()->check()) {
            return redirect()->route('assets.show', $asset->id);
        }

        return view('assets.public_show', compact('asset'));
    }

    /**
     * Register or update an RFID UID for the asset via web interface.
     */
    public function registerRfid(Request $request, Asset $asset)
    {
        $validated = $request->validate([
            'rfid_uid' => 'required|string|max:100|unique:assets,rfid_uid,'.$asset->id,
        ]);

        $oldValues = [
            'rfid_uid' => $asset->rfid_uid,
            'rfid_status' => $asset->rfid_status,
        ];

        $asset->rfid_uid = $validated['rfid_uid'];
        $asset->rfid_status = 'aktif';
        $asset->save();

        $staff = session('staff_it');
        AssetHistory::create([
            'asset_id' => $asset->id,
            'asset_name' => $asset->name,
            'action' => 'update',
            'changed_by_name' => $staff['name'],
            'changed_by_position' => $staff['position'],
            'changed_by_location' => $staff['location'],
            'old_values' => $oldValues,
            'new_values' => [
                'rfid_uid' => $validated['rfid_uid'],
                'rfid_status' => 'aktif',
            ],
        ]);

        return back()->with('success', 'RFID UID berhasil didaftarkan ke aset!');
    }

    /**
     * Delete/deregister the RFID UID from the asset (Administrator only).
     */
    public function deleteRfid(Asset $asset)
    {
        if (! auth()->user()?->isAdmin()) {
            return back()->with('error', 'Hanya Administrator yang diperbolehkan menghapus RFID.');
        }

        $oldValues = [
            'rfid_uid' => $asset->rfid_uid,
            'rfid_status' => $asset->rfid_status,
        ];

        $asset->rfid_uid = null;
        $asset->rfid_status = 'belum_terdaftar';
        $asset->save();

        $staff = session('staff_it');
        AssetHistory::create([
            'asset_id' => $asset->id,
            'asset_name' => $asset->name,
            'action' => 'update',
            'changed_by_name' => $staff['name'],
            'changed_by_position' => $staff['position'],
            'changed_by_location' => $staff['location'],
            'old_values' => $oldValues,
            'new_values' => [
                'rfid_uid' => null,
                'rfid_status' => 'belum_terdaftar',
            ],
        ]);

        return back()->with('success', 'RFID UID berhasil dihapus dari aset.');
    }

    /**
     * Toggle the RFID status between active and inactive.
     */
    public function toggleRfid(Asset $asset)
    {
        if (empty($asset->rfid_uid)) {
            return back()->with('error', 'RFID belum didaftarkan pada aset ini.');
        }

        $oldValues = ['rfid_status' => $asset->rfid_status];
        $newStatus = $asset->rfid_status === 'aktif' ? 'nonaktif' : 'aktif';

        $asset->rfid_status = $newStatus;
        $asset->save();

        $staff = session('staff_it');
        AssetHistory::create([
            'asset_id' => $asset->id,
            'asset_name' => $asset->name,
            'action' => 'update',
            'changed_by_name' => $staff['name'],
            'changed_by_position' => $staff['position'],
            'changed_by_location' => $staff['location'],
            'old_values' => $oldValues,
            'new_values' => ['rfid_status' => $newStatus],
        ]);

        $message = $newStatus === 'aktif' ? 'RFID berhasil diaktifkan kembali!' : 'RFID berhasil dinonaktifkan!';

        return back()->with('success', $message);
    }

    /**
     * Display a paginated log list of RFID change history logs.
     */
    public function rfidHistory()
    {
        $histories = AssetHistory::where(function ($query) {
            $query->where('old_values', 'like', '%rfid_uid%')
                ->orWhere('new_values', 'like', '%rfid_uid%')
                ->orWhere('old_values', 'like', '%rfid_status%')
                ->orWhere('new_values', 'like', '%rfid_status%')
                ->orWhere('changed_by_name', 'like', '%RFID%');
        })->orderBy('created_at', 'desc')->paginate(15);

        return view('assets.rfid.history', compact('histories'));
    }

    /**
     * Show the RFID scan validator screen.
     */
    public function showRfidValidator(Request $request)
    {
        if ($request->ajax() || $request->wantsJson()) {
            $validated = $request->validate(['rfid_uid' => 'required|string|max:255']);
            $rfidUid = $validated['rfid_uid'];
            $asset = Asset::where('rfid_uid', $rfidUid)->first();

            if (! $asset) {
                return response()->json([
                    'success' => false,
                    'message' => 'RFID belum terdaftar.',
                ], 404);
            }

            if ($asset->rfid_status !== 'aktif') {
                return response()->json(['success' => false, 'code' => 'RFID_INACTIVE', 'message' => 'RFID tidak aktif. Aktifkan kembali melalui pengelolaan aset.'], 409);
            }

            return response()->json([
                'success' => true,
                'data' => [
                    'id' => $asset->id,
                    'name' => $asset->name,
                    'asset_id' => $asset->asset_id,
                    'rfid_uid' => $asset->rfid_uid,
                    'status' => $asset->status,
                    'location' => $asset->room ?? '-',
                    'building' => $asset->building ?? '-',
                    'floor' => $asset->floor ?? '-',
                    'current_user' => $asset->current_user ?? '-',
                    'url' => route('assets.show', $asset->id),
                ],
            ]);
        }

        return redirect()->route('assets.scan', ['mode' => 'rfid']);
    }
}
