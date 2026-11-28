<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('investment_approvals',function(Blueprint $table){
            $table->id();
            $table->foreignId('case_id')->constrained('cases');
            $table->foreignId('run_id')->unique()->constrained('runs');
            $table->foreignId('user_id')->constrained();
            $table->string('alternative',24);
            $table->string('decision',16);
            $table->text('reason');
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('investment_approvals');
    }
};
