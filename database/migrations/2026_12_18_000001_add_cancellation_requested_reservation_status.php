<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE reservations MODIFY status ENUM('pending','confirmed','checked_in','completed','cancelled','no_show','expired','cancellation_requested') NOT NULL DEFAULT 'pending'");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::table('reservations')->where('status', 'cancellation_requested')->update(['status' => 'cancelled']);
            DB::statement("ALTER TABLE reservations MODIFY status ENUM('pending','confirmed','checked_in','completed','cancelled','no_show','expired') NOT NULL DEFAULT 'pending'");
        }
    }
};
