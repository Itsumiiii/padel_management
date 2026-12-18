<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('courts', function (Blueprint $table) {
            $table->dropColumn('weekend_price');
        });

        Schema::table('courts', function (Blueprint $table) {
            $table->decimal('weekend_percentage', 8, 4)->default(33.3333)->after('weekday_price');
        });
    }

    public function down(): void
    {
        Schema::table('courts', function (Blueprint $table) {
            $table->dropColumn('weekend_percentage');
        });

        Schema::table('courts', function (Blueprint $table) {
            $table->unsignedInteger('weekend_price')->default(200000)->after('weekday_price');
        });
    }
};
