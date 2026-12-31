<?php

namespace App\Services;

use App\Models\Asset;
use App\Models\MaintenanceTicket;

class MaintenanceAssetStatus
{
    public function hasActiveRepair(Asset $asset, ?int $exceptTicket = null): bool
    {
        return $asset->tickets()->whereIn('status', MaintenanceTicket::REPAIR_STATUSES)
            ->when($exceptTicket !== null, fn ($query) => $query->where('id', '!=', $exceptTicket))->exists();
    }

    public function canMarkUnderRepair(Asset $asset): bool
    {
        return in_array($asset->status, ['standby', 'digunakan', ...Asset::DAMAGED_STATUSES], true)
            && ! $asset->approvals()->where('status', 'pending')->exists();
    }

    /** Caller locks the asset inside a transaction before synchronizing ticket progress. */
    public function markUnderRepair(Asset $asset): bool
    {
        if (! $this->canMarkUnderRepair($asset)) {
            return false;
        }

        $asset->update(['status' => 'maintenance']);

        return true;
    }
}
