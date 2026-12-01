<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('webhook_delivery_attempts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('webhook_delivery_id');
            $table->unsignedBigInteger('webhook_endpoint_id');
            $table->string('event_id', 40);
            $table->unsignedInteger('attempt');
            $table->string('status', 20);
            $table->unsignedSmallInteger('response_code')->nullable();
            $table->string('error', 100)->nullable();
            $table->unsignedInteger('duration_ms');
            $table->dateTime('next_retry_at')->nullable();
            $table->dateTime('created_at');

            $table->foreign(['tenant_id', 'webhook_delivery_id'])
                ->references(['tenant_id', 'id'])->on('webhook_deliveries')->cascadeOnDelete();

            $table->unique(['webhook_delivery_id', 'attempt']);
            $table->index(['tenant_id', 'id']);
            $table->index(['tenant_id', 'webhook_endpoint_id', 'status', 'id'], 'attempts_tenant_endpoint_status_index');
            $table->index(['tenant_id', 'status', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('webhook_delivery_attempts');
    }
};
