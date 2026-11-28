<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('movements', function (Blueprint $table) {
            $table->timestampTz('excluded_at')->nullable();
            $table->foreignId('excluded_by')->nullable()->constrained('users');
            $table->text('exclusion_reason')->nullable();
        });
        Schema::table('periods', function (Blueprint $table) {
            $table->boolean('review_required')->default(false);
        });
        Schema::create('daily_operations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('case_id')->constrained('cases');
            $table->unsignedBigInteger('movement_id')->unique();
            $table->unsignedBigInteger('original_id')->nullable();
            $table->uuid('submission_key');
            $table->string('kind',20);
            $table->string('payment_mode',12);
            $table->string('party',160)->nullable();
            $table->date('due_on')->nullable();
            $table->decimal('amount',18,2);
            $table->timestampsTz();
            $table->unique(['case_id','id']);
            $table->unique(['case_id','submission_key']);
            $table->index(['case_id','due_on','kind']);
            $table->foreign(['case_id','movement_id'])->references(['case_id','id'])->on('movements');
            $table->foreign(['case_id','original_id'])->references(['case_id','id'])->on('daily_operations');
        });
        Schema::create('period_impacts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('case_id')->constrained('cases');
            $table->unsignedBigInteger('period_id');
            $table->unsignedBigInteger('entry_id');
            $table->unsignedInteger('previous_revision');
            $table->timestampTz('resolved_at')->nullable();
            $table->timestampsTz();
            $table->unique(['period_id','entry_id']);
            $table->foreign(['case_id','period_id'])->references(['case_id','id'])->on('periods');
            $table->foreign(['case_id','entry_id'])->references(['case_id','id'])->on('entries');
        });
        DB::table('cases')->select('id')->orderBy('id')->chunkById(100,function ($cases) {
            foreach ($cases as $case) DB::table('accounts')->insertOrIgnore([
                'case_id'=>$case->id,'code'=>'2104','name'=>'Préstamos financieros','group'=>'liability','active'=>true,
            ]);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('period_impacts');
        Schema::dropIfExists('daily_operations');
        Schema::table('periods', fn (Blueprint $table) => $table->dropColumn('review_required'));
        Schema::table('movements', function (Blueprint $table) {
            $table->dropConstrainedForeignId('excluded_by');
            $table->dropColumn(['excluded_at','exclusion_reason']);
        });
    }
};

