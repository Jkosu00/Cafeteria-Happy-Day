<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('pos_registers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('case_id')->constrained('cases');
            $table->string('name');
            $table->unsignedBigInteger('tolerance')->default(0);
            $table->boolean('active')->default(true);
            $table->unique(['case_id', 'name']);
        });
        Schema::create('pos_shifts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('case_id')->constrained('cases');
            $table->foreignId('register_id')->constrained('pos_registers');
            $table->foreignId('user_id')->constrained();
            $table->date('business_on');
            $table->unsignedBigInteger('opening');
            $table->string('status')->default('open');
            $table->jsonb('closing')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users');
            $table->timestamps();
        });
        DB::statement("CREATE UNIQUE INDEX pos_register_one_shift ON pos_shifts(register_id) WHERE status IN ('open','review')");
        DB::statement("CREATE UNIQUE INDEX pos_cashier_one_shift ON pos_shifts(case_id,user_id) WHERE status IN ('open','review')");
        Schema::create('stock_locations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('case_id')->constrained('cases');
            $table->string('name');
            $table->unique(['case_id','name']);
        });
        Schema::create('stock_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('case_id')->constrained('cases');
            $table->string('sku',40);
            $table->string('name',120);
            $table->string('family',40);
            $table->string('unit',32);
            $table->text('source')->nullable();
            $table->string('purchase_unit',32)->nullable();
            $table->decimal('pack',16,4)->default(1);
            $table->string('policy',20);
            $table->unsignedBigInteger('price')->nullable();
            $table->unsignedSmallInteger('tax_bps')->nullable();
            $table->string('tax_kind',24)->default('pending');
            $table->boolean('active')->default(true);
            $table->boolean('favorite')->default(false);
            $table->jsonb('components')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();
            $table->unique(['case_id','sku']);
        });
        Schema::create('stock_suppliers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('case_id')->constrained('cases');
            $table->string('name');
            $table->string('mode');
            $table->unsignedSmallInteger('lead_days');
            $table->jsonb('schedule');
            $table->text('source');
            $table->boolean('active')->default(true);
            $table->unique(['case_id','name']);
        });
        Schema::create('stock_supply_links', function (Blueprint $table) {
            $table->foreignId('item_id')->constrained('stock_items');
            $table->foreignId('supplier_id')->constrained('stock_suppliers');
            $table->boolean('preferred')->default(false);
            $table->primary(['item_id','supplier_id']);
        });
        Schema::create('stock_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('case_id')->constrained('cases');
            $table->foreignId('supplier_id')->constrained('stock_suppliers');
            $table->foreignId('user_id')->constrained();
            $table->date('expected_on');
            $table->string('status')->default('draft');
            $table->foreignId('approved_by')->nullable()->constrained('users');
            $table->text('note')->nullable();
            $table->timestamps();
            $table->index(['case_id','status','expected_on']);
        });
        Schema::create('stock_order_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('stock_orders');
            $table->foreignId('item_id')->constrained('stock_items');
            $table->decimal('quantity',16,4);
            $table->decimal('accepted',16,4)->default(0);
            $table->decimal('factor',16,4);
            $table->string('unit',32);
            $table->unsignedBigInteger('pack_price');
            $table->unique(['order_id','item_id']);
        });
        Schema::create('stock_receipts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('case_id')->constrained('cases');
            $table->foreignId('order_id')->constrained('stock_orders');
            $table->foreignId('user_id')->constrained();
            $table->uuid('request_key');
            $table->date('received_on');
            $table->jsonb('detail');
            $table->foreignId('entry_id')->nullable()->constrained('entries');
            $table->timestamps();
            $table->unique(['case_id','request_key']);
        });
        Schema::create('stock_invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('case_id')->constrained('cases');
            $table->foreignId('supplier_id')->constrained('stock_suppliers');
            $table->foreignId('receipt_id')->unique()->constrained('stock_receipts');
            $table->foreignId('entry_id')->nullable()->constrained('entries');
            $table->string('folio',100);
            $table->foreignId('evidence_id')->nullable()->constrained('evidence');
            $table->unsignedBigInteger('total');
            $table->date('due_on');
            $table->timestamp('created_at');
            $table->unique(['case_id','supplier_id','folio']);
        });
        Schema::create('stock_preparations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('case_id')->constrained('cases');
            $table->foreignId('item_id')->constrained('stock_items');
            $table->foreignId('location_id')->constrained('stock_locations');
            $table->foreignId('user_id')->constrained();
            $table->string('label',120);
            $table->string('status');
            $table->decimal('portions',16,4)->nullable();
            $table->unsignedBigInteger('material_cost')->default(0);
            $table->unsignedBigInteger('conversion_cost')->nullable();
            $table->jsonb('sources')->nullable();
            $table->timestamps();
        });
        Schema::create('stock_lots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('case_id')->constrained('cases');
            $table->foreignId('item_id')->constrained('stock_items');
            $table->foreignId('location_id')->constrained('stock_locations');
            $table->foreignId('supplier_id')->nullable()->constrained('stock_suppliers');
            $table->foreignId('receipt_id')->nullable()->constrained('stock_receipts');
            $table->foreignId('preparation_id')->nullable()->constrained('stock_preparations');
            $table->foreignId('origin_id')->nullable()->constrained('stock_lots');
            $table->string('external_lot',100)->nullable();
            $table->string('ownership',18)->default('own');
            $table->decimal('quantity',16,4);
            $table->unsignedBigInteger('value');
            $table->date('received_on');
            $table->date('expires_on')->nullable();
            $table->timestamp('blocked_at')->nullable();
            $table->index(['case_id','item_id','location_id','expires_on']);
        });
        Schema::create('stock_moves', function (Blueprint $table) {
            $table->id();
            $table->foreignId('case_id')->constrained('cases');
            $table->foreignId('item_id')->constrained('stock_items');
            $table->foreignId('lot_id')->constrained('stock_lots');
            $table->foreignId('user_id')->constrained();
            $table->date('occurred_on');
            $table->decimal('quantity',16,4);
            $table->bigInteger('value');
            $table->string('kind',32);
            $table->string('reference',100);
            $table->text('note')->nullable();
            $table->index(['case_id','item_id','occurred_on']);
            $table->index(['case_id','reference']);
        });
        Schema::create('stock_counts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('case_id')->constrained('cases');
            $table->foreignId('lot_id')->constrained('stock_lots');
            $table->foreignId('user_id')->constrained();
            $table->foreignId('approved_by')->nullable()->constrained('users');
            $table->decimal('counted',16,4);
            $table->decimal('expected',16,4);
            $table->unsignedBigInteger('version_move')->nullable();
            $table->string('status');
            $table->text('reason');
            $table->timestamps();
        });
        Schema::create('stock_suggestions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('case_id')->constrained('cases');
            $table->foreignId('item_id')->constrained('stock_items');
            $table->foreignId('supplier_id')->constrained('stock_suppliers');
            $table->foreignId('user_id')->constrained();
            $table->foreignId('order_id')->nullable()->constrained('stock_orders');
            $table->string('fingerprint',64);
            $table->string('status')->default('proposed');
            $table->jsonb('snapshot');
            $table->text('reason')->nullable();
            $table->timestamps();
            $table->unique(['case_id','fingerprint']);
        });
        Schema::create('pos_sales', function (Blueprint $table) {
            $table->id();
            $table->foreignId('case_id')->constrained('cases');
            $table->foreignId('shift_id')->constrained('pos_shifts');
            $table->foreignId('user_id')->constrained();
            $table->foreignId('entry_id')->nullable()->constrained('entries');
            $table->uuid('request_key');
            $table->string('reference',45);
            $table->date('business_on');
            $table->unsignedBigInteger('subtotal');
            $table->unsignedBigInteger('tax');
            $table->unsignedBigInteger('total');
            $table->unsignedBigInteger('cost');
            $table->string('payment_state');
            $table->string('inventory_state');
            $table->boolean('takeaway')->default(false);
            $table->timestamps();
            $table->unique(['case_id','request_key']);
            $table->unique(['case_id','reference']);
            $table->index(['case_id','business_on']);
        });
        Schema::create('pos_sale_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_id')->constrained('pos_sales');
            $table->foreignId('item_id')->constrained('stock_items');
            $table->decimal('quantity',16,4);
            $table->unsignedBigInteger('price');
            $table->unsignedBigInteger('discount');
            $table->unsignedBigInteger('tax');
            $table->unsignedBigInteger('total');
            $table->unsignedBigInteger('cost');
            $table->jsonb('snapshot');
        });
        Schema::create('pos_returns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('case_id')->constrained('cases');
            $table->foreignId('sale_id')->constrained('pos_sales');
            $table->foreignId('sale_line_id')->constrained('pos_sale_lines');
            $table->foreignId('shift_id')->constrained('pos_shifts');
            $table->foreignId('user_id')->constrained();
            $table->foreignId('entry_id')->nullable()->constrained('entries');
            $table->uuid('request_key');
            $table->decimal('quantity',16,4);
            $table->unsignedBigInteger('amount');
            $table->unsignedBigInteger('tax');
            $table->string('disposition');
            $table->text('reason');
            $table->timestamps();
            $table->unique(['case_id','request_key']);
        });
        Schema::create('pos_tenders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shift_id')->constrained('pos_shifts');
            $table->foreignId('sale_id')->nullable()->constrained('pos_sales');
            $table->foreignId('return_id')->nullable()->constrained('pos_returns');
            $table->string('method',20);
            $table->bigInteger('applied');
            $table->unsignedBigInteger('received')->default(0);
            $table->unsignedBigInteger('change')->default(0);
            $table->text('reason')->nullable();
            $table->foreignId('entry_id')->nullable()->constrained('entries');
            $table->foreignId('user_id')->constrained();
            $table->timestamp('created_at');
            $table->index(['shift_id','method']);
        });
        Schema::create('academic_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('case_id')->constrained('cases');
            $table->foreignId('sale_id')->constrained('pos_sales');
            $table->foreignId('original_id')->nullable()->constrained('academic_documents');
            $table->string('identifier',45)->unique();
            $table->string('kind');
            $table->string('mode');
            $table->string('status');
            $table->jsonb('payload');
            $table->timestamps();
            $table->index(['case_id','status']);
        });
        Schema::create('academic_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('document_id')->constrained('academic_documents');
            $table->foreignId('user_id')->nullable()->constrained();
            $table->string('action');
            $table->text('reason')->nullable();
            $table->timestamp('created_at');
        });
        Schema::create('operations_settings', function (Blueprint $table) {
            $table->foreignId('case_id')->primary()->constrained('cases');
            $table->string('next_simulation')->default('accept');
            $table->jsonb('facts')->nullable();
            $table->timestamps();
        });

        Schema::create('operational_sources', function (Blueprint $table) {
            $table->foreignId('movement_id')->primary()->constrained('movements');
            $table->foreignId('case_id')->constrained('cases');
            $table->string('source',32);
            $table->string('reference',100);
            $table->unique(['case_id','reference']);
        });

        foreach (DB::table('cases')->pluck('id') as $caseId) {
            DB::table('accounts')->insertOrIgnore([
                ['case_id'=>$caseId,'code'=>'1109','name'=>'Tarjetas por liquidar','group'=>'asset'],
                ['case_id'=>$caseId,'code'=>'2105','name'=>'Recepciones pendientes de facturar','group'=>'liability'],
                ['case_id'=>$caseId,'code'=>'5107','name'=>'Comisiones de adquirente','group'=>'expense'],
            ]);
        }
    }

    public function down(): void
    {
        foreach (['operational_sources','operations_settings','academic_events','academic_documents','pos_tenders','pos_returns','pos_sale_lines','pos_sales',
            'stock_suggestions','stock_counts','stock_moves','stock_lots','stock_preparations','stock_invoices','stock_receipts',
            'stock_order_lines','stock_orders','stock_supply_links','stock_suppliers','stock_items','stock_locations','pos_shifts','pos_registers'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
