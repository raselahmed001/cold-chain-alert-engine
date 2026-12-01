<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Composite (tenant_id, id) foreign keys let the database itself reject
        // cross-tenant relations. Later tables follow the same pattern.
        Schema::create('readings', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('sensor_id');
            $table->decimal('value', 10, 3);
            $table->dateTime('recorded_at');
            $table->dateTime('created_at');

            $table->foreign(['tenant_id', 'sensor_id'])
                ->references(['tenant_id', 'id'])->on('sensors')->cascadeOnDelete();

            // Rejects duplicates and serves every rule evaluation and history query.
            $table->unique(['sensor_id', 'recorded_at']);
            $table->index(['tenant_id', 'sensor_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('readings');
    }
};
