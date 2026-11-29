<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('inputs', fn (Blueprint $table) => $table->jsonb('ledger_source')->nullable());
        Schema::table('controls', function (Blueprint $table) {
            $table->boolean('indeterminate')->default(false);
            $table->decimal('manual',22,10)->nullable()->change();
            $table->decimal('difference',22,10)->nullable()->change();
        });
    }

    public function down(): void
    {
        \Illuminate\Support\Facades\DB::table('controls')->where('indeterminate',true)
            ->update(['manual'=>0,'difference'=>0,'within_tolerance'=>false]);
        Schema::table('controls', function (Blueprint $table) {
            $table->decimal('manual',22,10)->nullable(false)->change();
            $table->decimal('difference',22,10)->nullable(false)->change();
            $table->dropColumn('indeterminate');
        });
        Schema::table('inputs', fn (Blueprint $table) => $table->dropColumn('ledger_source'));
    }
};
