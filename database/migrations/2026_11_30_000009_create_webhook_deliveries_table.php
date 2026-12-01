<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('webhook_deliveries', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('webhook_event_id');
            $table->unsignedBigInteger('webhook_endpoint_id');
            $table->string('status', 20);
            // Total attempts ever made.
            $table->unsignedInteger('attempts')->default(0);
            // Attempts in the current retry cycle; reset by a manual re-send.
            $table->unsignedInteger('cycle_attempts')->default(0);
            $table->dateTime('next_attempt_at')->nullable();
            $table->dateTime('locked_until')->nullable();
            $table->dateTime('delivered_at')->nullable();
            $table->timestamps();

            $table->foreign(['tenant_id', 'webhook_event_id'])
                ->references(['tenant_id', 'id'])->on('webhook_events')->cascadeOnDelete();
            $table->foreign(['tenant_id', 'webhook_endpoint_id'])
                ->references(['tenant_id', 'id'])->on('webhook_endpoints')->cascadeOnDelete();

            $table->unique(['webhook_event_id', 'webhook_endpoint_id']);
            $table->unique(['tenant_id', 'id']);
            $table->index(['tenant_id', 'status', 'id']);
            $table->index(['tenant_id', 'webhook_endpoint_id', 'status']);
            $table->index(['status', 'next_attempt_at']);
            $table->index(['status', 'locked_until']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('webhook_deliveries');
    }
};
