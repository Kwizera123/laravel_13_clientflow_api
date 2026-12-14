<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('tickets', function (Blueprint $table) {
            $table->id();

            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('customer_email');
            $table->string('subject');
            $table->text('body');
            $table->string('status')->default('pending'); // pending, ai_processed, resolved
            $table->string('category')->nullable(); // billing, technical_support, sales_lead, spam
            $table->string('urgency')->nullable(); // low, medium, high, critical
            $table->string('sentiment')->nullable(); // positive, neutral, frustrated
            $table->text('ai_suggested_reply')->nullable();
            $table->decimal('ai_confidence', 4, 3)->nullable(); // e.g. 0.945
            $table->timestamp('processed_at')->nullable();

            $table->timestamps();

            $table->index(['workspace_id', 'status']);
            $table->index(['workspace_id', 'urgency']);
            
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tickets');
    }
};
