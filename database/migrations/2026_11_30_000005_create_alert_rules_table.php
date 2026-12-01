<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('alert_rules', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('sensor_id');
            $table->string('operator', 2);
            $table->decimal('threshold', 10, 3);
            $table->unsignedInteger('duration_minutes');
            $table->string('state', 20)->default('ok');
            // Readings at or before this time can no longer change the rule state.
            $table->dateTime('last_resolved_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->foreign(['tenant_id', 'sensor_id'])
                ->references(['tenant_id', 'id'])->on('sensors')->cascadeOnDelete();
            $table->unique(['tenant_id', 'id']);
            $table->index(['tenant_id', 'sensor_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('alert_rules');
    }
};
