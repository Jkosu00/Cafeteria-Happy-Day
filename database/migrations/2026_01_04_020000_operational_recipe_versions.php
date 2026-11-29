<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('recipes', function (Blueprint $t) {
            $t->foreignId('output_item_id')->nullable()->constrained('stock_items');
            $t->jsonb('ingredients')->nullable();
            $t->decimal('expected_yield',18,4)->nullable();
        });
        Schema::table('stock_preparations', function (Blueprint $t) {
            $t->foreignId('recipe_id')->nullable()->constrained('recipes');
        });
    }

    public function down(): void
    {
        Schema::table('stock_preparations', fn (Blueprint $t) => $t->dropConstrainedForeignId('recipe_id'));
        Schema::table('recipes', function (Blueprint $t) {
            $t->dropConstrainedForeignId('output_item_id');
            $t->dropColumn(['ingredients','expected_yield']);
        });
    }
};
