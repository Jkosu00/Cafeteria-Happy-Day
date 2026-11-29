<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::statement("ALTER TABLE customer_orders ADD CONSTRAINT customer_order_status_check CHECK
            (status IN ('pending','confirmed','preparing','ready','delivered','cancelled')
            AND ((status = 'delivered') = (sale_id IS NOT NULL)))");
        // Preserve legacy genealogy. New origins must already exist and precede their descendants.
        DB::statement('ALTER TABLE stock_lots ADD CONSTRAINT lot_origin_precedes_child
            CHECK (origin_id IS NULL OR origin_id < id) NOT VALID');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE stock_lots DROP CONSTRAINT lot_origin_precedes_child');
        DB::statement('ALTER TABLE customer_orders DROP CONSTRAINT customer_order_status_check');
    }
};
