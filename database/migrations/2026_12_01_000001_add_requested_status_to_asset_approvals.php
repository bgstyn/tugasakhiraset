<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('asset_approvals', function (Blueprint $table) {
            $table->string('requested_status')->nullable();
        });
    }

    public function down(): void
    {
        // Do not silently discard approval targets when rolling back code.
        if (DB::table('asset_approvals')->whereNotNull('requested_status')->exists()) {
            throw new RuntimeException('Backup and resolve status-correction approvals before removing requested_status.');
        }
        Schema::table('asset_approvals', fn (Blueprint $table) => $table->dropColumn('requested_status'));
    }
};
