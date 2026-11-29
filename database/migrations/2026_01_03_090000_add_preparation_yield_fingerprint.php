<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_preparations', function (Blueprint $table) {
            $table->string('yield_fingerprint', 64)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('stock_preparations', function (Blueprint $table) {
            $table->dropColumn('yield_fingerprint');
        });
    }
};
