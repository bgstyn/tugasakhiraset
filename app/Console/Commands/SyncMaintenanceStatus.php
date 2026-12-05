<?php

namespace App\Console\Commands;

use App\Models\Asset;
use App\Models\MaintenanceTicket;
use App\Services\MaintenanceAssetStatus;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class SyncMaintenanceStatus extends Command
{
    protected $signature = 'assets:sync-maintenance {--apply : Apply and audit changes; otherwise only preview}';

    protected $description = 'Align normal asset statuses with tickets that are being repaired or awaiting parts';

    public function handle(MaintenanceAssetStatus $status): int
    {
        $changed = 0;
        Asset::whereHas('tickets', fn ($query) => $query->whereIn('status', MaintenanceTicket::REPAIR_STATUSES))
            ->chunkById(100, function ($assets) use ($status, &$changed) {
                foreach ($assets as $candidate) {
                    DB::transaction(function () use ($candidate, $status, &$changed) {
                        $asset = Asset::lockForUpdate()->find($candidate->id);
                        if (! $asset || ! $status->hasActiveRepair($asset) || ! $status->canMarkUnderRepair($asset)) {
                            return;
                        }
                        $this->line($asset->asset_id.': '.$asset->status.' -> maintenance');
                        if ($this->option('apply')) {
                            $status->markUnderRepair($asset);
                        }
                        $changed++;
                    });
                }
            });
        $this->info(($this->option('apply') ? 'Updated: ' : 'Would update: ').$changed);

        return self::SUCCESS;
    }
}
