<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('courts', function (Blueprint $table) {
            $table->unsignedInteger('weekday_price')->default(150000)->after('court_type');
            $table->unsignedInteger('weekend_price')->default(200000)->after('weekday_price');
        });
    }

    public function down(): void
    {
        Schema::table('courts', function (Blueprint $table) {
            $table->dropColumn(['weekday_price', 'weekend_price']);
        });
    }
};
