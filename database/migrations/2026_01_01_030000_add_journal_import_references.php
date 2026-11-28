<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('entries', function (Blueprint $t) {
            $t->string('external_key', 100)->nullable();
            $t->unique(['case_id', 'external_key']);
        });
        Schema::create('movement_sources', function (Blueprint $t) {
            $t->foreignId('case_id')->constrained('cases');
            $t->unsignedBigInteger('movement_id');
            $t->unsignedBigInteger('evidence_id');
            $t->primary(['movement_id', 'evidence_id']);
            $t->foreign(['case_id', 'movement_id'])->references(['case_id', 'id'])->on('movements')->cascadeOnDelete();
            $t->foreign(['case_id', 'evidence_id'])->references(['case_id', 'id'])->on('evidence');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('movement_sources');
        Schema::table('entries', function (Blueprint $t) {
            $t->dropUnique(['case_id', 'external_key']);
            $t->dropColumn('external_key');
        });
    }
};
