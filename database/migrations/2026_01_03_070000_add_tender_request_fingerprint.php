<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pos_tenders', function (Blueprint $table) {
            $table->string('request_fingerprint', 64)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('pos_tenders', function (Blueprint $table) {
            $table->dropColumn('request_fingerprint');
        });
    }
};
