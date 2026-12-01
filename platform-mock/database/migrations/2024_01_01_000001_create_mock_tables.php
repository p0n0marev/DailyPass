<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mock_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->text('value')->nullable();
            $table->timestamps();
        });

        Schema::create('mock_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->string('subscriber_id')->unique();
            $table->string('status'); // REGISTERED | UNREGISTERED
            $table->timestamps();
        });

        Schema::create('mock_charges', function (Blueprint $table) {
            $table->id();
            $table->string('external_trx_id')->unique();
            $table->string('subscriber_id');
            $table->string('amount');
            $table->string('currency');
            $table->string('status_code');
            $table->string('status_detail')->nullable();
            $table->string('internal_trx_id')->nullable();
            $table->string('reference_id')->nullable();
            $table->string('timestamp')->nullable();
            $table->json('request_payload')->nullable();
            $table->timestamps();
        });

        Schema::create('mock_sms_messages', function (Blueprint $table) {
            $table->id();
            $table->string('direction'); // MT | MO
            $table->string('source_address')->nullable();
            $table->string('destination_address')->nullable();
            $table->text('message');
            $table->json('payload')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mock_sms_messages');
        Schema::dropIfExists('mock_charges');
        Schema::dropIfExists('mock_subscriptions');
        Schema::dropIfExists('mock_settings');
    }
};
