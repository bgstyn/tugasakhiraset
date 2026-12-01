<?php

namespace App\Services;

use App\Models\Asset;
use App\Models\AssetApproval;
use App\Models\AssetHistory;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AssetStatusApproval
{
    public function request(Asset $asset, string $target, string $reason, ?string $document = null, ?string $notes = null): AssetApproval
    {
        abort_unless(auth()->check(), 403);

        return DB::transaction(function () use ($asset, $target, $reason, $document, $notes) {
            $asset = Asset::query()->lockForUpdate()->findOrFail($asset->id);
            if ($asset->approvals()->where('status', 'pending')->exists() || str_starts_with($asset->status, 'pending_')) {
                throw ValidationException::withMessages(['status' => 'Aset ini sudah memiliki pengajuan status yang menunggu persetujuan.']);
            }
            $correction = $asset->status === 'write_off';
            if ($target === $asset->status || ! array_key_exists($target, Asset::STATUS_LABELS)
                || (! $correction && ! in_array($target, ['fraud', 'write_off'], true))) {
                throw ValidationException::withMessages(['status' => 'Pilih status tujuan yang sesuai untuk pengajuan ini.']);
            }
            $actor = AssetHistory::currentActor();
            $previous = $asset->status;
            $type = $correction ? 'write_off' : $target;
            $approval = AssetApproval::create([
                'asset_id' => $asset->id, 'asset_name' => $asset->name, 'type' => $type,
                'previous_status' => $previous, 'requested_status' => $correction ? $target : null,
                'reason' => $reason, 'notes' => $notes, 'document_path' => $document,
                'requested_by_name' => $actor['changed_by_name'],
                'requested_by_position' => $actor['changed_by_position'], 'status' => 'pending',
            ]);
            if (! $correction) {
                $asset->update(['status' => $type === 'fraud' ? 'pending_fraud_approval' : 'pending_write_off_approval']);
            }
            AssetHistory::create([
                'asset_id' => $asset->id, 'asset_name' => $asset->name, 'action' => 'approval_requested',
                ...$actor, 'old_values' => ['status' => $previous],
                'new_values' => ['status' => $asset->status, 'requested_status' => $target, 'approval_id' => $approval->id, 'approval_reason' => $reason],
            ]);

            return $approval;
        });
    }

    public function resolve(AssetApproval $approval, bool $approve, ?string $reason = null): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403);
        DB::transaction(function () use ($approval, $approve, $reason) {
            // Match the lock order used by submissions: asset first, then request.
            $asset = $approval->asset_id ? Asset::query()->lockForUpdate()->find($approval->asset_id) : null;
            $approval = AssetApproval::query()->lockForUpdate()->findOrFail($approval->id);
            if ($approval->status !== 'pending') {
                throw ValidationException::withMessages(['approval' => 'Pengajuan ini sudah diproses sebelumnya.']);
            }
            $correction = $approval->requested_status !== null;
            $expected = $correction ? 'write_off' : ($approval->type === 'fraud' ? 'pending_fraud_approval' : 'pending_write_off_approval');
            if ($approve && (! $asset || $asset->status !== $expected)) {
                throw ValidationException::withMessages(['approval' => 'Status aset sudah berubah atau aset tidak tersedia. Muat ulang dan periksa pengajuan.']);
            }
            $actor = AssetHistory::currentActor();
            $before = $asset?->status;
            if ($asset && ($approve || (! $correction && $asset->status === $expected))) {
                $asset->update(['status' => $approve ? ($approval->requested_status ?? $approval->type) : $approval->previous_status]);
            }
            $approval->update($approve ? [
                'status' => 'approved', 'approved_by' => $actor['changed_by_name'], 'approved_at' => now(),
            ] : [
                'status' => 'rejected', 'rejected_by' => $actor['changed_by_name'], 'rejected_at' => now(), 'rejection_reason' => $reason,
            ]);
            if ($asset) {
                AssetHistory::create([
                    'asset_id' => $asset->id, 'asset_name' => $asset->name,
                    'action' => $approve ? 'approval_approved' : 'approval_rejected', ...$actor,
                    'old_values' => ['status' => $before],
                    'new_values' => ['status' => $asset->status, 'approval_id' => $approval->id, 'requested_status' => $approval->requested_status, 'rejection_reason' => $reason],
                ]);
            }
        });
    }
}
