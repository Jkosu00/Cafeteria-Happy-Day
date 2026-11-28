<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recipes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('case_id')->constrained('cases');
            $t->string('name');
            $t->integer('version');
            $t->decimal('standard_portion', 18, 6)->nullable();
            $t->text('instructions')->nullable();
            $t->timestampsTz();
            $t->unique(['case_id', 'id']);
            $t->unique(['case_id', 'name', 'version']);
        });
        Schema::create('batches', function (Blueprint $t) {
            $t->id();
            $t->foreignId('case_id')->constrained('cases');
            $t->string('code');
            $t->unsignedBigInteger('recipe_id');
            $t->unsignedBigInteger('period_id');
            $t->unsignedBigInteger('evidence_id')->nullable();
            $t->date('made_on');
            $t->unsignedInteger('portions');
            $t->decimal('processed_kg', 18, 6);
            $t->unsignedInteger('wip_units')->default(0);
            $t->decimal('wip_material', 8, 6)->default(0);
            $t->decimal('wip_conversion', 8, 6)->default(0);
            $t->jsonb('planned_controls');
            $t->text('note')->nullable();
            $t->timestampsTz();
            $t->unique(['case_id', 'id']);
            $t->unique(['case_id', 'code']);
            $t->foreign(['case_id', 'recipe_id'])->references(['case_id', 'id'])->on('recipes');
            $t->foreign(['case_id', 'period_id'])->references(['case_id', 'id'])->on('periods');
            $t->foreign(['case_id', 'evidence_id'])->references(['case_id', 'id'])->on('evidence');
        });
        Schema::create('batch_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('case_id')->constrained('cases');
            $t->unsignedBigInteger('batch_id');
            $t->unsignedBigInteger('evidence_id')->nullable();
            $t->string('category');
            $t->string('concept');
            $t->string('unit');
            $t->decimal('quantity', 18, 6);
            $t->decimal('unit_cost', 18, 6);
            $t->decimal('standard_quantity', 18, 6)->nullable();
            $t->decimal('standard_price', 18, 6)->nullable();
            $t->boolean('avoidable')->default(false);
            $t->boolean('fixed')->default(false);
            $t->timestampsTz();
            $t->foreign(['case_id', 'batch_id'])->references(['case_id', 'id'])->on('batches');
            $t->foreign(['case_id', 'evidence_id'])->references(['case_id', 'id'])->on('evidence');
        });
        Schema::create('batch_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('case_id')->constrained('cases');
            $t->unsignedBigInteger('batch_id');
            $t->foreignId('actor_id')->constrained('users');
            $t->unsignedBigInteger('evidence_id')->nullable();
            $t->unsignedBigInteger('correction_of')->nullable();
            $t->string('event_key');
            $t->string('kind');
            $t->string('stage');
            $t->timestampTz('observed_at');
            $t->string('responsible');
            $t->decimal('value', 18, 6)->nullable();
            $t->string('unit')->nullable();
            $t->string('instrument')->nullable();
            $t->text('note')->nullable();
            $t->timestampsTz();
            $t->unique(['case_id', 'id']);
            $t->unique(['case_id', 'event_key']);
            $t->unique('correction_of');
            $t->foreign(['case_id', 'batch_id'])->references(['case_id', 'id'])->on('batches');
            $t->foreign(['case_id', 'evidence_id'])->references(['case_id', 'id'])->on('evidence');
            $t->foreign(['case_id', 'correction_of'])->references(['case_id', 'id'])->on('batch_events');
        });
        Schema::create('losses', function (Blueprint $t) {
            $t->id();
            $t->foreignId('case_id')->constrained('cases');
            $t->unsignedBigInteger('batch_id');
            $t->unsignedBigInteger('event_id')->unique();
            $t->string('cause');
            $t->decimal('kg', 18, 6);
            $t->decimal('avoidable_cost_kg', 18, 6)->nullable();
            $t->boolean('abnormal');
            $t->boolean('storage_related');
            $t->timestampsTz();
            $t->foreign(['case_id', 'batch_id'])->references(['case_id', 'id'])->on('batches');
            $t->foreign(['case_id', 'event_id'])->references(['case_id', 'id'])->on('batch_events');
        });
        Schema::create('alternatives', function (Blueprint $t) {
            $t->id();
            $t->foreignId('case_id')->constrained('cases');
            $t->string('code', 12);
            $t->string('name');
            $t->text('package');
            $t->decimal('reference_budget', 18, 2)->nullable();
            $t->integer('version')->default(1);
            $t->unsignedBigInteger('batch_id')->nullable();
            $t->timestampsTz();
            $t->unique(['case_id', 'id']);
            $t->unique(['case_id', 'code']);
            $t->foreign(['case_id', 'batch_id'])->references(['case_id', 'id'])->on('batches');
        });
        Schema::create('alternative_checks', function (Blueprint $t) {
            $t->id();
            $t->foreignId('case_id')->constrained('cases');
            $t->unsignedBigInteger('alternative_id');
            $t->unsignedBigInteger('evidence_id')->nullable();
            $t->string('criterion');
            $t->string('state')->default('pending');
            $t->text('note')->nullable();
            $t->date('checked_on')->nullable();
            $t->foreignId('user_id')->nullable()->constrained();
            $t->timestampsTz();
            $t->unique(['alternative_id', 'criterion']);
            $t->foreign(['case_id', 'alternative_id'])->references(['case_id', 'id'])->on('alternatives');
            $t->foreign(['case_id', 'evidence_id'])->references(['case_id', 'id'])->on('evidence');
        });
        Schema::create('scenario_versions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('case_id')->constrained('cases');
            $t->unsignedBigInteger('period_id')->nullable();
            $t->unsignedInteger('period_revision')->nullable();
            $t->string('name');
            $t->decimal('rate', 16, 12);
            $t->unsignedInteger('years');
            $t->decimal('tax_rate', 16, 12)->nullable();
            $t->string('perspective');
            $t->jsonb('snapshot');
            $t->timestampsTz();
            $t->unique(['case_id', 'id']);
            $t->foreign(['case_id', 'period_id'])->references(['case_id', 'id'])->on('periods');
        });
        Schema::create('runs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('case_id')->constrained('cases');
            $t->unsignedBigInteger('scenario_version_id');
            $t->foreignId('user_id')->constrained();
            $t->string('engine_version');
            $t->char('fingerprint', 64);
            $t->jsonb('comparison');
            $t->timestampsTz();
            $t->unique(['case_id', 'id']);
            $t->unique(['case_id', 'fingerprint']);
            $t->foreign(['case_id', 'scenario_version_id'])->references(['case_id', 'id'])->on('scenario_versions');
        });
        Schema::create('annual_rows', function (Blueprint $t) {
            $t->id();
            $t->foreignId('case_id')->constrained('cases');
            $t->unsignedBigInteger('run_id');
            $t->string('alternative');
            $t->unsignedInteger('year');
            $t->jsonb('data');
            $t->unique(['run_id', 'alternative', 'year']);
            $t->foreign(['case_id', 'run_id'])->references(['case_id', 'id'])->on('runs');
        });
        Schema::create('indicators', function (Blueprint $t) {
            $t->id();
            $t->foreignId('case_id')->constrained('cases');
            $t->unsignedBigInteger('run_id');
            $t->string('alternative');
            $t->jsonb('data');
            $t->unique(['run_id', 'alternative']);
            $t->foreign(['case_id', 'run_id'])->references(['case_id', 'id'])->on('runs');
        });
        Schema::create('controls', function (Blueprint $t) {
            $t->id();
            $t->foreignId('case_id')->constrained('cases');
            $t->unsignedBigInteger('run_id');
            $t->unsignedBigInteger('evidence_id');
            $t->foreignId('user_id')->constrained();
            $t->string('alternative');
            $t->string('indicator');
            $t->decimal('manual', 22, 10);
            $t->decimal('difference', 22, 10);
            $t->boolean('within_tolerance');
            $t->text('procedure');
            $t->timestampsTz();
            $t->index(['run_id', 'alternative', 'indicator', 'id']);
            $t->foreign(['case_id', 'run_id'])->references(['case_id', 'id'])->on('runs');
            $t->foreign(['case_id', 'evidence_id'])->references(['case_id', 'id'])->on('evidence');
        });
        Schema::create('reports', function (Blueprint $t) {
            $t->id();
            $t->foreignId('case_id')->constrained('cases');
            $t->unsignedBigInteger('run_id');
            $t->foreignId('user_id')->constrained();
            $t->string('state');
            $t->string('audience');
            $t->char('fingerprint', 64);
            $t->jsonb('snapshot');
            $t->timestampsTz();
            $t->unique(['case_id', 'fingerprint']);
            $t->foreign(['case_id', 'run_id'])->references(['case_id', 'id'])->on('runs');
        });
        Schema::create('import_batches', function (Blueprint $t) {
            $t->id();
            $t->foreignId('case_id')->constrained('cases');
            $t->unsignedBigInteger('period_id');
            $t->foreignId('user_id')->constrained();
            $t->string('name');
            $t->char('sha256', 64);
            $t->string('state');
            $t->jsonb('payload');
            $t->timestampsTz();
            $t->unique(['case_id', 'period_id', 'sha256']);
            $t->foreign(['case_id', 'period_id'])->references(['case_id', 'id'])->on('periods');
        });
    }

    public function down(): void
    {
        foreach (['import_batches', 'reports', 'controls', 'indicators', 'annual_rows', 'runs', 'scenario_versions', 'alternative_checks', 'alternatives', 'losses', 'batch_events', 'batch_lines', 'batches', 'recipes'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
