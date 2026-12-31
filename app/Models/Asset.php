<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

class Asset extends Model
{
    use HasFactory;

    public const DAMAGED_STATUSES = ['rusak', 'rusak_ringan', 'rusak_sedang'];

    public const STATUS_LABELS = [
        'standby' => 'Standby', 'digunakan' => 'Digunakan', 'maintenance' => 'Dalam perbaikan',
        'rusak_ringan' => 'Rusak ringan', 'rusak_sedang' => 'Rusak sedang',
        'rusak' => 'Rusak', 'fraud' => 'Hilang / investigasi', 'write_off' => 'Write Off',
    ];

    /** Only full asset forms explicitly choose a destination alongside status. */
    public bool $preserveLocationOnStatusChange = false;

    protected $fillable = [
        'name',
        'asset_id',
        'government_inventory_number',
        'serial_number',
        'category',
        'brand',
        'model',
        'specification',
        'building',
        'floor',
        'room',
        'current_user',
        'year',
        'status',
        'rfid_uid',
        'rfid_status',
        'photo',
    ];

    protected static function boot()
    {
        parent::boot();

        static::saving(function ($asset) {
            if (empty($asset->asset_id)) {
                $asset->asset_id = self::nextInventoryCode();
            }
        });

        static::updating(function ($asset) {
            if ($asset->isDirty('status')) {
                $asset->validateStatusTransition($asset->status);
            }

            if ($asset->isDirty('status')) {
                $newStatus = $asset->status;
                $toWarehouse = $newStatus === 'standby' || in_array($newStatus, self::DAMAGED_STATUSES, true);
                if ($toWarehouse) {
                    $asset->current_user = null;
                }
                if (! $asset->preserveLocationOnStatusChange) {
                    $destination = match (true) {
                        $toWarehouse => 'Gudang Jurusan',
                        $newStatus === 'fraud' => 'Gudang Investigasi',
                        $newStatus === 'write_off' => 'Gudang Arsip',
                        default => null,
                    };
                    if ($destination !== null) {
                        $asset->building = 'Gedung TI';
                        $asset->floor = '1';
                        $asset->room = $destination;
                    }
                }
            }

            $dirty = $asset->getDirty();
            $loggedActions = [];
            foreach ($dirty as $field => $newValue) {
                $oldValue = $asset->getOriginal($field);
                if ($oldValue === $newValue) {
                    continue;
                }

                $action = null;
                if ($field === 'status') {
                    $action = 'status_change';
                } elseif (in_array($field, ['building', 'floor', 'room'])) {
                    $action = 'location_change';
                } elseif ($field === 'current_user') {
                    $action = 'assignment_change';
                } elseif ($field === 'rfid_uid') {
                    $action = 'rfid_change';
                }

                if ($action && ! in_array($action, $loggedActions)) {
                    AssetHistory::create([
                        'asset_id' => $asset->id,
                        'asset_name' => $asset->name,
                        'action' => $action,
                        ...AssetHistory::currentActor(),
                        'old_values' => [$field => $oldValue],
                        'new_values' => [$field => $newValue],
                    ]);
                    $loggedActions[] = $action;
                }
            }
        });

        static::deleting(function ($asset) {
            if ($asset->status === 'write_off') {
                throw new \Exception('Aset dengan status Write Off bersifat arsip permanen dan tidak boleh dihapus.');
            }
        });
    }

    /** Advisory code; the unique database index remains the final duplicate guard. */
    public static function nextInventoryCode(int $offset = 0): string
    {
        $prefix = 'TIPNP-'.now()->year.'-';
        $latest = self::where('asset_id', 'like', $prefix.'%')
            ->orderByRaw('LENGTH(asset_id) DESC')->orderByDesc('asset_id')->value('asset_id');
        $next = $latest && preg_match('/-(\d+)$/', $latest, $matches) ? (int) $matches[1] + 1 : 1;

        return $prefix.str_pad($next + $offset, 4, '0', STR_PAD_LEFT);
    }

    public function validateStatusTransition(string $status): void
    {
        if ($this->getOriginal('status') === 'write_off' && $status !== 'write_off' && ! auth()->user()?->isAdmin()) {
            throw ValidationException::withMessages([
                'status' => 'Perubahan status Write Off oleh staf harus diajukan untuk persetujuan Administrator.',
            ]);
        }
    }

    public function requiresStatusApproval(string $status): bool
    {
        return ! auth()->user()?->isAdmin() && $status !== $this->status
            && ($this->status === 'write_off' || in_array($status, ['fraud', 'write_off'], true));
    }

    public function publicQrUrl(): string
    {
        $path = route('assets.public.short-show', [
            'inventory_code' => rawurlencode($this->asset_id),
        ], false);

        return rtrim(config('app.url'), '/').$path;
    }

    public function getQrPngUrlAttribute(): string
    {
        return route('assets.qr', ['asset' => $this, 'format' => 'png'], false);
    }

    public function getQrSvgUrlAttribute(): string
    {
        return route('assets.qr', ['asset' => $this, 'format' => 'svg'], false);
    }

    /**
     * Get the histories for the asset.
     */
    public function histories(): HasMany
    {
        return $this->hasMany(AssetHistory::class);
    }

    /**
     * Get the approval requests for this asset.
     */
    public function approvals(): HasMany
    {
        return $this->hasMany(AssetApproval::class);
    }

    /**
     * Get the bundles this asset belongs to.
     */
    public function bundles(): BelongsToMany
    {
        return $this->belongsToMany(AssetBundle::class, 'asset_bundle_items')
            ->withTimestamps();
    }

    /**
     * Get the maintenance tickets for the asset.
     */
    public function tickets(): HasMany
    {
        return $this->hasMany(MaintenanceTicket::class, 'asset_id');
    }

    public function maintenanceLogs(): HasMany
    {
        return $this->hasMany(MaintenanceLog::class);
    }
}
