<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('charge_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('subscriber_id')->constrained('subscribers')->cascadeOnDelete();
            $table->date('billing_date');
            $table->string('external_trx_id')->unique();
            $table->decimal('amount', 12, 2);
            $table->string('currency', 8);
            $table->string('status', 32);
            $table->string('platform_status_code', 16)->nullable();
            $table->string('platform_status_detail')->nullable();
            $table->string('reference_id')->nullable();
            $table->string('internal_trx_id')->nullable();
            $table->unsignedInteger('attempt_number')->default(1);
            $table->timestamp('charged_at')->nullable();
            $table->json('raw_response')->nullable();
            $table->timestamps();

            $table->index(['subscriber_id', 'billing_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('charge_attempts');
    }
};
