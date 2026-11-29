<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('stock_lots', fn (Blueprint $t) => $t->unsignedInteger('commission_bps')->nullable());
        DB::statement('ALTER TABLE stock_lots ADD CHECK (commission_bps BETWEEN 0 AND 10000)');
        Schema::create('consignment_settlements', function (Blueprint $t) {
            $t->id();
            $t->foreignId('case_id')->constrained('cases');
            $t->foreignId('supplier_id')->constrained('stock_suppliers');
            $t->foreignId('user_id')->constrained();
            $t->uuid('request_key');
            $t->date('due_on');
            $t->bigInteger('amount');
            $t->foreignId('entry_id')->nullable()->constrained('entries');
            $t->unique(['case_id','request_key']);
        });
        Schema::create('consignment_activity', function (Blueprint $t) {
            $t->id();
            $t->foreignId('lot_id')->constrained('stock_lots');
            $t->foreignId('sale_line_id')->constrained('pos_sale_lines');
            $t->foreignId('return_id')->nullable()->unique()->constrained('pos_returns');
            $t->foreignId('settlement_id')->nullable()->constrained('consignment_settlements');
            $t->decimal('quantity',18,4);
            $t->bigInteger('commission');
            $t->bigInteger('due');
        });
        DB::statement('CREATE UNIQUE INDEX consignment_sale_once ON consignment_activity(sale_line_id) WHERE return_id IS NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('consignment_activity');
        Schema::dropIfExists('consignment_settlements');
        Schema::table('stock_lots', fn (Blueprint $t) => $t->dropColumn('commission_bps'));
    }
};
