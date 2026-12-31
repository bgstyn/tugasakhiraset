<?php

namespace App\Http\Controllers;

use App\Models\Asset;
use App\Models\AssetApproval;
use App\Models\ReplacementRequest;
use App\Services\AssetStatusApproval;
use App\Services\PublicUploads;
use Illuminate\Http\Request;

class AssetApprovalController extends Controller
{
    /**
     * Admin: Display list of pending/all approval requests.
     */
    public function index(Request $request)
    {
        $filter = $request->get('filter', 'pending');

        $query = AssetApproval::with('asset')->orderBy('created_at', 'desc');
        $repQuery = ReplacementRequest::with(['asset', 'requester'])->orderBy('created_at', 'desc');

        if ($filter === 'pending') {
            $query->where('status', 'pending');
            $repQuery->where('status', 'pending');
        }

        $approvals = $query->paginate(20, ['*'], 'approvals_page')->withQueryString();
        $replacements = $repQuery->paginate(20, ['*'], 'replacements_page')->withQueryString();

        $pendingApprovalsCount = AssetApproval::where('status', 'pending')->count();
        $pendingReplacementsCount = ReplacementRequest::where('status', 'pending')->count();
        $pendingCount = $pendingApprovalsCount + $pendingReplacementsCount;

        return view('admin.approvals.index', compact('approvals', 'replacements', 'filter', 'pendingCount', 'pendingApprovalsCount', 'pendingReplacementsCount'));
    }

    /**
     * Teknisi: Submit a new approval request for fraud or write_off.
     * Called from the asset show page modal.
     */
    public function store(Request $request, AssetStatusApproval $service, PublicUploads $uploads)
    {
        $validated = $request->validate([
            'asset_id' => 'required|exists:assets,id',
            'type' => 'required|in:fraud,write_off',
            'requested_status' => 'nullable|in:standby,digunakan,maintenance,rusak,rusak_ringan,rusak_sedang,fraud',
            'reason' => 'required|string|min:10|max:1000',
            'notes' => 'nullable|string|max:500',
            'document' => PublicUploads::documentRule($request->file('document')),
        ], PublicUploads::messages(['document']));
        $asset = Asset::findOrFail($validated['asset_id']);
        $target = $asset->status === 'write_off' ? ($validated['requested_status'] ?? $validated['type']) : $validated['type'];
        $uploads->transaction(function (PublicUploads $files) use ($request, $asset, $target, $validated, $service) {
            $document = $request->hasFile('document') ? $files->store($request->file('document'), 'approvals', 'document') : null;
            $service->request($asset, $target, $validated['reason'], $document, $validated['notes'] ?? null);
        });

        return back()->with('success', 'Pengajuan perubahan status dikirim dan menunggu persetujuan Administrator.');
    }

    public function approve(AssetApproval $approval, AssetStatusApproval $service)
    {
        $service->resolve($approval, true);

        return back()->with('success', 'Pengajuan perubahan status aset telah disetujui.');
    }

    /**
     * Teknisi: Submit a new replacement request.
     */
    public function storeReplacement(Request $request, Asset $asset)
    {
        $validated = $request->validateWithBag('replacement', [
            'reason' => 'required|string|min:10|max:1000',
            'ticket_id' => 'nullable|exists:maintenance_tickets,id',
        ], [
            'reason.required' => 'Isi alasan penggantian aset.',
            'reason.min' => 'Alasan penggantian minimal 10 karakter.',
            'reason.max' => 'Alasan penggantian maksimal 1000 karakter.',
        ]);

        $user = auth()->user();

        $existingPending = ReplacementRequest::where('asset_id', $asset->id)
            ->where('status', 'pending')
            ->exists();

        if ($existingPending) {
            return back()->with('error', 'Aset ini sudah memiliki pengajuan penggantian (replacement) yang tertunda.');
        }

        ReplacementRequest::create([
            'asset_id' => $asset->id,
            'ticket_id' => $validated['ticket_id'] ?? null,
            'requested_by' => $user->id,
            'reason' => $validated['reason'],
            'status' => 'pending',
        ]);

        return back()->with('success', 'Pengajuan penggantian aset berhasil dikirim ke Administrator.');
    }

    /**
     * Admin: Approve a replacement request.
     */
    public function approveReplacement(Request $request, ReplacementRequest $replacement)
    {
        if ($replacement->status !== 'pending') {
            return back()->with('error', 'Pengajuan replacement ini sudah diproses.');
        }

        $user = auth()->user();

        $replacement->update([
            'status' => 'approved',
            'resolved_by' => $user->id,
            'notes' => $request->input('notes'),
            'resolved_at' => now(),
        ]);

        $asset = $replacement->asset;
        if ($asset) {
            $asset->status = 'rusak';
            $asset->save();
        }

        return back()->with('success', 'Pengajuan penggantian aset berhasil disetujui. Status aset otomatis diubah menjadi Rusak.');
    }

    /**
     * Admin: Reject a replacement request.
     */
    public function rejectReplacement(Request $request, ReplacementRequest $replacement)
    {
        $request->validate([
            'notes' => 'required|string|min:5|max:500',
        ]);

        if ($replacement->status !== 'pending') {
            return back()->with('error', 'Pengajuan replacement ini sudah diproses.');
        }

        $user = auth()->user();

        $replacement->update([
            'status' => 'rejected',
            'resolved_by' => $user->id,
            'notes' => $request->input('notes'),
            'resolved_at' => now(),
        ]);

        return back()->with('success', 'Pengajuan penggantian aset ditolak.');
    }

    /**
     * Admin: Reject an approval request.
     */
    public function reject(Request $request, AssetApproval $approval, AssetStatusApproval $service)
    {
        $validated = $request->validate(['rejection_reason' => 'required|string|min:5|max:500']);
        $service->resolve($approval, false, $validated['rejection_reason']);

        return back()->with('success', 'Pengajuan perubahan status aset telah ditolak.');
    }
}
