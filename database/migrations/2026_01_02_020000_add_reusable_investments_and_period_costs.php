<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('investment_decisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('case_id')->constrained('cases');
            $table->string('title',170);
            $table->text('required_service');
            $table->string('criterion',24)->default('vpn_before');
            $table->string('reference_code',12)->nullable();
            $table->timestampsTz();
            $table->unique(['case_id','id']);
        });
        Schema::table('alternatives',function (Blueprint $table) {
            $table->unsignedBigInteger('decision_id')->nullable();
            $table->timestampTz('archived_at')->nullable();
            $table->boolean('zero_baseline')->default(false);
            $table->jsonb('savings')->nullable();
            $table->foreign(['case_id','decision_id'])->references(['case_id','id'])->on('investment_decisions');
        });
        Schema::table('scenario_versions',function (Blueprint $table) {
            $table->unsignedBigInteger('decision_id')->nullable();
            $table->foreign(['case_id','decision_id'])->references(['case_id','id'])->on('investment_decisions');
        });
        Schema::create('period_costs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('case_id')->constrained('cases');
            $table->unsignedBigInteger('period_id');
            $table->unsignedBigInteger('evidence_id')->nullable();
            $table->foreignId('user_id')->constrained();
            $table->string('method',16);
            $table->string('nature',16);
            $table->string('origin',180);
            $table->text('note')->nullable();
            $table->jsonb('inputs');
            $table->timestampsTz();
            $table->unique(['case_id','period_id']);
            $table->foreign(['case_id','period_id'])->references(['case_id','id'])->on('periods');
            $table->foreign(['case_id','evidence_id'])->references(['case_id','id'])->on('evidence');
        });
        Schema::create('replacement_analyses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('case_id')->constrained('cases');
            $table->unsignedBigInteger('run_id');
            $table->foreignId('user_id')->constrained();
            $table->unsignedBigInteger('evidence_id')->nullable();
            $table->string('title',150);
            $table->jsonb('inputs');
            $table->jsonb('results');
            $table->char('fingerprint',64);
            $table->timestampsTz();
            $table->unique(['run_id','fingerprint']);
            $table->foreign(['case_id','run_id'])->references(['case_id','id'])->on('runs');
            $table->foreign(['case_id','evidence_id'])->references(['case_id','id'])->on('evidence');
        });
        DB::table('cases')->orderBy('id')->chunkById(100,function ($cases) {
            foreach ($cases as $case) {
                $reference=DB::table('alternatives')->where('case_id',$case->id)->where('code','R')->value('code');
                $id=DB::table('investment_decisions')->insertGetId([
                    'case_id'=>$case->id,'title'=>mb_substr($case->decision,0,170),
                    'required_service'=>'Procesar el volumen habitual con el mismo alcance de control y las condiciones documentadas de espacio, capacidad y operación.',
                    'reference_code'=>$reference,'created_at'=>now(),'updated_at'=>now(),
                ]);
                DB::table('alternatives')->where('case_id',$case->id)->update(['decision_id'=>$id]);
                if ($reference) DB::table('alternatives')->where('case_id',$case->id)->where('code',$reference)->update(['zero_baseline'=>true]);
                DB::table('scenario_versions')->where('case_id',$case->id)->update(['decision_id'=>$id]);
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('replacement_analyses');
        Schema::dropIfExists('period_costs');
        Schema::table('scenario_versions', function (Blueprint $table) {
            $table->dropForeign(['case_id','decision_id']); $table->dropColumn('decision_id');
        });
        Schema::table('alternatives',function (Blueprint $table) {
            $table->dropForeign(['case_id','decision_id']); $table->dropColumn(['decision_id','archived_at','zero_baseline','savings']);
        });
        Schema::dropIfExists('investment_decisions');
    }
};

