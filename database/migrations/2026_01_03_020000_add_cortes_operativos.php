<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('stock_preparations',function(Blueprint $table){
            $table->jsonb('closing')->nullable();
        });
        Schema::create('pos_historical_summaries',function(Blueprint $table){
            $table->id();
            $table->foreignId('case_id')->constrained('cases');
            $table->foreignId('user_id')->constrained();
            $table->foreignId('evidence_id')->constrained('evidence');
            $table->foreignId('entry_id')->nullable()->constrained('entries');
            $table->date('starts_on');
            $table->date('ends_on');
            $table->unsignedBigInteger('total');
            $table->string('coverage',500);
            $table->uuid('request_key');
            $table->timestamp('created_at');
            $table->index(['case_id','starts_on','ends_on']);
            $table->unique(['case_id','request_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pos_historical_summaries');
        Schema::table('stock_preparations',fn(Blueprint $table)=>$table->dropColumn('closing'));
    }
};
