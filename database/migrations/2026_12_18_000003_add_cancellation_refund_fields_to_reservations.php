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
            $table->text('cancellation_reason')->nullable();
            $table->decimal('refund_amount', 14, 2)->nullable();
            $table->text('cancellation_rejection_reason')->nullable();
            $table->timestamp('cancellation_requested_at')->nullable();
            $table->timestamp('cancellation_processed_at')->nullable();
            $table->boolean('refund_completed')->default(false);
            $table->timestamp('refund_completed_at')->nullable();
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE reservations MODIFY status ENUM('pending','confirmed','checked_in','completed','cancelled','no_show','expired','cancellation_requested','paid','refund_completed') NOT NULL DEFAULT 'pending'");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::table('reservations')->whereIn('status', ['paid', 'refund_completed'])->update(['status' => 'completed']);
            DB::statement("ALTER TABLE reservations MODIFY status ENUM('pending','confirmed','checked_in','completed','cancelled','no_show','expired','cancellation_requested') NOT NULL DEFAULT 'pending'");
        }

        Schema::table('reservations', function (Blueprint $table) {
            $table->dropColumn([
                'cancellation_reason',
                'refund_amount',
                'cancellation_rejection_reason',
                'cancellation_requested_at',
                'cancellation_processed_at',
                'refund_completed',
                'refund_completed_at',
            ]);
        });
    }
};
