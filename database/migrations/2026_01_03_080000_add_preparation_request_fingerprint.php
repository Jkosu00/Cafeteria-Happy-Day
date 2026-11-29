<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_preparations', function (Blueprint $table) {
            $table->uuid('request_key')->nullable();
            $table->string('request_fingerprint', 64)->nullable();
            $table->unique(['case_id', 'request_key'], 'stock_preparations_case_request_unique');
        });
    }

    public function down(): void
    {
        Schema::table('stock_preparations', function (Blueprint $table) {
            $table->dropUnique('stock_preparations_case_request_unique');
            $table->dropColumn(['request_key', 'request_fingerprint']);
        });
    }
};
