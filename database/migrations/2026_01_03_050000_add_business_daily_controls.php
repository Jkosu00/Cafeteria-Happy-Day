<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_moves', function (Blueprint $table): void {
            $table->string('loss_stage', 20)->nullable();
            $table->index(['case_id', 'loss_stage', 'occurred_on']);
        });
        Schema::create('pos_refund_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('case_id')->constrained('cases');
            $table->foreignId('sale_id')->constrained('pos_sales');
            $table->foreignId('sale_line_id')->constrained('pos_sale_lines');
            $table->foreignId('user_id')->constrained();
            $table->foreignId('reviewed_by')->nullable()->constrained('users');
            $table->uuid('request_key')->unique();
            $table->decimal('quantity',16,4);
            $table->string('method', 12);
            $table->string('disposition', 12);
            $table->text('reason');
            $table->string('status', 12)->default('pending');
            $table->text('decision_note')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
            $table->index(['case_id','status']);
        });
        Schema::create('pos_tender_reviews', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('shift_id')->constrained('pos_shifts');
            $table->foreignId('user_id')->constrained();
            $table->foreignId('evidence_id')->nullable()->constrained('evidence');
            $table->string('method',12);
            $table->bigInteger('expected');
            $table->bigInteger('observed');
            $table->text('note');
            $table->timestamps();
            $table->unique(['shift_id','method']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pos_tender_reviews');
        Schema::dropIfExists('pos_refund_requests');
        Schema::table('stock_moves', function (Blueprint $table): void {
            $table->dropIndex(['case_id', 'loss_stage', 'occurred_on']);
            $table->dropColumn('loss_stage');
        });
    }
};

