<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const ORIGINAL = [
        'standby', 'digunakan', 'maintenance', 'rusak', 'fraud', 'write_off',
        'pending_fraud_approval', 'pending_write_off_approval',
    ];

    private const LEVELS = ['rusak_ringan', 'rusak_sedang'];

    public function up(): void
    {
        $this->changeStatus([...self::ORIGINAL, ...self::LEVELS]);
    }

    public function down(): void
    {
        if (DB::table('assets')->whereIn('status', self::LEVELS)->exists()
            || DB::table('asset_approvals')->where('status', 'pending')
                ->where(fn ($query) => $query->whereIn('previous_status', self::LEVELS)
                    ->orWhereIn('requested_status', self::LEVELS))->exists()) {
            throw new RuntimeException('Selesaikan pengajuan dan ubah status rusak ringan/sedang sebelum rollback.');
        }

        $this->changeStatus(self::ORIGINAL);
    }

    private function changeStatus(array $statuses): void
    {
        Schema::table('assets', function (Blueprint $table) use ($statuses) {
            $table->enum('status', $statuses)->default('standby')->change();
            // SQLite rebuilds the table and otherwise drops the other enum's CHECK.
            if (DB::getDriverName() === 'sqlite') {
                $table->enum('rfid_status', ['belum_terdaftar', 'aktif', 'nonaktif'])
                    ->default('belum_terdaftar')->change();
            }
        });
    }
};
