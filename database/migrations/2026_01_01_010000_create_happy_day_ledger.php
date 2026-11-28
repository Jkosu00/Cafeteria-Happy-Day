<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cases', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('scope')->unique();
            $t->string('company');
            $t->string('activity');
            $t->text('process');
            $t->text('decision');
            $t->jsonb('team')->nullable();
            $t->text('contact')->nullable();
            $t->char('currency', 3)->default('USD');
            $t->string('timezone')->default('America/El_Salvador');
            $t->timestampsTz();
        });
        Schema::create('memberships', function (Blueprint $t) {
            $t->foreignId('case_id')->constrained('cases');
            $t->foreignId('user_id')->constrained();
            $t->string('role');
            $t->unique(['case_id', 'user_id', 'role']);
        });
        Schema::create('periods', function (Blueprint $t) {
            $t->id();
            $t->foreignId('case_id')->constrained('cases');
            $t->date('starts_on');
            $t->date('ends_on');
            $t->string('status')->default('open');
            $t->unsignedInteger('revision')->default(1);
            $t->unsignedInteger('next_number')->default(1);
            $t->timestampsTz();
            $t->unique(['case_id', 'id']);
            $t->unique(['case_id', 'starts_on']);
        });
        Schema::create('evidence', function (Blueprint $t) {
            $t->id();
            $t->foreignId('case_id')->constrained('cases');
            $t->foreignId('user_id')->constrained();
            $t->string('title');
            $t->string('kind');
            $t->string('origin');
            $t->string('locator');
            $t->date('document_date')->nullable();
            $t->string('path');
            $t->char('sha256', 64);
            $t->string('mime');
            $t->boolean('restricted')->default(true);
            $t->timestampsTz();
            $t->unique(['case_id', 'id']);
            $t->unique(['case_id', 'sha256']);
        });
        Schema::create('inputs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('case_id')->constrained('cases');
            $t->string('key');
            $t->string('label');
            $t->decimal('value', 22, 10)->nullable();
            $t->string('unit');
            $t->text('dependency');
            $t->string('nature')->default('pending');
            $t->date('effective_on')->nullable();
            $t->text('note')->nullable();
            $t->unsignedInteger('version')->default(1);
            $t->timestampsTz();
            $t->unique(['case_id', 'key']);
            $t->unique(['case_id', 'id']);
        });
        Schema::create('input_sources', function (Blueprint $t) {
            $t->foreignId('case_id')->constrained('cases');
            $t->unsignedBigInteger('input_id');
            $t->unsignedBigInteger('evidence_id');
            $t->string('confirms');
            $t->primary(['input_id', 'evidence_id']);
            $t->foreign(['case_id', 'input_id'])->references(['case_id', 'id'])->on('inputs');
            $t->foreign(['case_id', 'evidence_id'])->references(['case_id', 'id'])->on('evidence');
        });
        Schema::create('accounts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('case_id')->constrained('cases');
            $t->string('code', 12);
            $t->string('name');
            $t->string('group');
            $t->boolean('active')->default(true);
            $t->unique(['case_id', 'id']);
            $t->unique(['case_id', 'code']);
        });
        Schema::create('movements', function (Blueprint $t) {
            $t->id();
            $t->foreignId('case_id')->constrained('cases');
            $t->unsignedBigInteger('period_id');
            $t->unsignedBigInteger('evidence_id')->nullable();
            $t->string('reference');
            $t->string('type');
            $t->date('occurred_on');
            $t->date('accrued_on')->nullable();
            $t->date('paid_on')->nullable();
            $t->text('description');
            $t->decimal('amount', 18, 2);
            $t->timestampsTz();
            $t->unique(['case_id', 'id']);
            $t->unique(['case_id', 'reference']);
            $t->foreign(['case_id', 'period_id'])->references(['case_id', 'id'])->on('periods');
            $t->foreign(['case_id', 'evidence_id'])->references(['case_id', 'id'])->on('evidence');
        });
        Schema::create('entries', function (Blueprint $t) {
            $t->id();
            $t->foreignId('case_id')->constrained('cases');
            $t->unsignedBigInteger('period_id');
            $t->unsignedBigInteger('movement_id')->nullable();
            $t->unsignedBigInteger('reverses_id')->nullable();
            $t->foreignId('user_id')->constrained();
            $t->string('kind');
            $t->string('status')->default('draft');
            $t->date('posted_on');
            $t->text('description');
            $t->unsignedInteger('number')->nullable();
            $t->unsignedInteger('version')->default(1);
            $t->timestampTz('published_at')->nullable();
            $t->timestampsTz();
            $t->unique(['case_id', 'id']);
            $t->unique(['period_id', 'number']);
            $t->unique('reverses_id');
            $t->index(['case_id', 'period_id', 'status', 'posted_on']);
            $t->foreign(['case_id', 'period_id'])->references(['case_id', 'id'])->on('periods');
            $t->foreign(['case_id', 'movement_id'])->references(['case_id', 'id'])->on('movements');
            $t->foreign(['case_id', 'reverses_id'])->references(['case_id', 'id'])->on('entries');
        });
        Schema::create('lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('case_id')->constrained('cases');
            $t->unsignedBigInteger('entry_id');
            $t->unsignedBigInteger('account_id');
            $t->decimal('debit', 18, 2);
            $t->decimal('credit', 18, 2);
            $t->foreign(['case_id', 'entry_id'])->references(['case_id', 'id'])->on('entries')->cascadeOnDelete();
            $t->foreign(['case_id', 'account_id'])->references(['case_id', 'id'])->on('accounts');
            $t->index(['case_id', 'account_id', 'entry_id']);
        });
        Schema::create('reconciliations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('case_id')->constrained('cases');
            $t->unsignedBigInteger('period_id');
            $t->unsignedBigInteger('account_id');
            $t->foreignId('user_id')->constrained();
            $t->unsignedBigInteger('evidence_id')->nullable();
            $t->decimal('observed', 18, 2);
            $t->text('note');
            $t->timestampsTz();
            $t->unique(['period_id', 'account_id']);
            $t->foreign(['case_id', 'period_id'])->references(['case_id', 'id'])->on('periods');
            $t->foreign(['case_id', 'account_id'])->references(['case_id', 'id'])->on('accounts');
            $t->foreign(['case_id', 'evidence_id'])->references(['case_id', 'id'])->on('evidence');
        });
        Schema::create('audit_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('case_id')->constrained('cases');
            $t->foreignId('user_id')->constrained();
            $t->string('action');
            $t->string('resource');
            $t->unsignedBigInteger('resource_id');
            $t->jsonb('details');
            $t->timestampTz('created_at');
            $t->index(['case_id', 'created_at']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE lines ADD CONSTRAINT lines_single_side CHECK ((debit > 0 AND credit = 0) OR (credit > 0 AND debit = 0))');
            DB::statement('ALTER TABLE periods ADD CONSTRAINT periods_order CHECK (ends_on >= starts_on)');
        }
    }

    public function down(): void
    {
        foreach (['audit_events', 'reconciliations', 'lines', 'entries', 'movements', 'accounts', 'input_sources', 'inputs', 'evidence', 'periods', 'memberships', 'cases'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
