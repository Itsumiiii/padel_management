<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('courts')->update(['weekend_percentage' => 25]);
        Schema::table('courts', function (Blueprint $table) {
            $table->decimal('weekend_percentage', 8, 4)->default(25)->change();
        });
    }

    public function down(): void
    {
        DB::table('courts')->update(['weekend_percentage' => 33.3333]);
        Schema::table('courts', function (Blueprint $table) {
            $table->decimal('weekend_percentage', 8, 4)->default(33.3333)->change();
        });
    }
};
