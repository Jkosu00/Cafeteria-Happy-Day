<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assets', function (Blueprint $t) {
            $t->id();
            $t->foreignId('case_id')->constrained('cases');
            $t->unsignedBigInteger('alternative_id');
            $t->unsignedBigInteger('evidence_id')->nullable();
            $t->string('name');
            $t->string('classification');
            $t->decimal('cost', 18, 2);
            $t->decimal('residual', 18, 2)->nullable();
            $t->unsignedInteger('life')->nullable();
            $t->unsignedInteger('fiscal_life')->nullable();
            $t->text('policy');
            $t->timestampsTz();
            $t->foreign(['case_id', 'alternative_id'])->references(['case_id', 'id'])->on('alternatives');
            $t->foreign(['case_id', 'evidence_id'])->references(['case_id', 'id'])->on('evidence');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assets');
    }
};
