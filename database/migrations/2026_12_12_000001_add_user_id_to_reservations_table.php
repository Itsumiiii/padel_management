<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            $table->foreignId('user_id')
                ->nullable()
                ->after('reservation_number')
                ->constrained()
                ->nullOnDelete();

            $table->index(['user_id', 'booking_date']);
        });
    }

    public function down(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            $table->dropForeign(['user_id']);
            $table->dropIndex(['user_id', 'booking_date']);
            $table->dropColumn('user_id');
        });
    }
};
