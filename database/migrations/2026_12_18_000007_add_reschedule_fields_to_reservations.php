<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            $table->foreignId('reschedule_court_id')->nullable()->after('court_id')->constrained('courts')->nullOnDelete();
            $table->date('reschedule_booking_date')->nullable();
            $table->timestamp('reschedule_start_at')->nullable();
            $table->timestamp('reschedule_end_at')->nullable();
            $table->decimal('reschedule_refund_amount', 14, 2)->nullable();
            $table->decimal('reschedule_additional_amount', 14, 2)->nullable();
            $table->boolean('reschedule_additional_paid')->default(false);
            $table->timestamp('reschedule_requested_at')->nullable();
            $table->string('reschedule_previous_status', 30)->nullable();
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE reservations MODIFY status ENUM('pending','confirmed','checked_in','completed','cancelled','no_show','expired','cancellation_requested','paid','refund_completed','reschedule_requested') NOT NULL DEFAULT 'pending'");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::table('reservations')->where('status', 'reschedule_requested')->update(['status' => 'pending']);
            DB::statement("ALTER TABLE reservations MODIFY status ENUM('pending','confirmed','checked_in','completed','cancelled','no_show','expired','cancellation_requested','paid','refund_completed') NOT NULL DEFAULT 'pending'");
        }

        Schema::table('reservations', function (Blueprint $table) {
            $table->dropConstrainedForeignId('reschedule_court_id');
            $table->dropColumn([
                'reschedule_booking_date',
                'reschedule_start_at',
                'reschedule_end_at',
                'reschedule_refund_amount',
                'reschedule_additional_amount',
                'reschedule_additional_paid',
                'reschedule_requested_at',
                'reschedule_previous_status',
            ]);
        });
    }
};
