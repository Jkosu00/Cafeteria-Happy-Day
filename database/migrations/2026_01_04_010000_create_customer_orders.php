<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('customer_orders', function (Blueprint $t) {
            $t->id();
            $t->foreignId('case_id')->constrained('cases');
            $t->foreignId('user_id')->constrained();
            $t->uuid('request_key');
            $t->uuid('sale_key')->unique();
            $t->string('fingerprint', 64);
            $t->string('customer', 150)->nullable();
            $t->jsonb('lines');
            $t->string('status')->default('pending');
            $t->foreignId('sale_id')->nullable()->unique()->constrained('pos_sales');
            $t->timestamp('expires_at')->nullable()->index();
            $t->timestamps();
            $t->unique(['case_id', 'request_key']);
        });
        Schema::create('order_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('order_id')->constrained('customer_orders');
            $t->foreignId('user_id')->nullable()->constrained();
            $t->string('status');
            $t->timestamp('created_at');
            $t->unique(['order_id','status']);
        });
        Schema::create('order_reservations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('order_id')->constrained('customer_orders');
            $t->unsignedInteger('line_index');
            $t->foreignId('lot_id')->constrained('stock_lots');
            $t->decimal('quantity',18,4);
            $t->unique(['order_id','line_index','lot_id']);
            $t->index('lot_id');
        });
        DB::statement('ALTER TABLE order_reservations ADD CHECK (quantity > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('order_reservations');
        Schema::dropIfExists('order_events');
        Schema::dropIfExists('customer_orders');
    }
};
