<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sensors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('external_id', 100);
            $table->string('name');
            $table->string('location');
            $table->string('unit', 20)->default('°C');
            $table->unsignedInteger('offline_after_minutes');
            $table->dateTime('last_reading_at')->nullable();
            $table->decimal('last_value', 10, 3)->nullable();
            $table->dateTime('offline_due_at');
            $table->dateTime('offline_since')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['tenant_id', 'external_id']);
            $table->unique(['tenant_id', 'id']);
            $table->index(['offline_since', 'offline_due_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sensors');
    }
};
