<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('assets', function (Blueprint $table) {
            $table->unsignedBigInteger('corroborating_evidence_id')->nullable();
            $table->foreign(['case_id', 'corroborating_evidence_id'])->references(['case_id', 'id'])->on('evidence');
        });
    }

    public function down(): void
    {
        Schema::table('assets', function (Blueprint $table) {
            $table->dropForeign(['case_id', 'corroborating_evidence_id']);
            $table->dropColumn('corroborating_evidence_id');
        });
    }
};
