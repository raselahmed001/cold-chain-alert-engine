<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Transactional outbox: written in the same transaction as the state change.
        Schema::create('webhook_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('event_id', 40)->unique();
            $table->string('type', 40);
            $table->string('dedupe_key', 120);
            // The exact body that is signed and sent on every attempt.
            $table->text('payload');
            $table->timestamps();

            $table->unique(['tenant_id', 'dedupe_key']);
            $table->unique(['tenant_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('webhook_events');
    }
};
