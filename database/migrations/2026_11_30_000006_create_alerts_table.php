<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('alerts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('sensor_id');
            $table->unsignedBigInteger('alert_rule_id');
            // Equals alert_rule_id while the alert is open, NULL afterwards.
            // The unique index guarantees one open alert per rule.
            $table->unsignedBigInteger('open_rule_id')->nullable()->unique();
            $table->string('state', 20);
            // Snapshot of the rule, so history stays correct after the rule is edited.
            $table->string('operator', 2);
            $table->decimal('threshold', 10, 3);
            $table->unsignedInteger('duration_minutes');
            $table->dateTime('started_at');
            $table->dateTime('triggered_at');
            $table->decimal('triggered_value', 10, 3);
            $table->dateTime('ended_at')->nullable();
            $table->decimal('resolved_value', 10, 3)->nullable();
            $table->timestamps();

            $table->foreign(['tenant_id', 'sensor_id'])
                ->references(['tenant_id', 'id'])->on('sensors')->cascadeOnDelete();
            $table->foreign(['tenant_id', 'alert_rule_id'])
                ->references(['tenant_id', 'id'])->on('alert_rules')->cascadeOnDelete();

            $table->unique(['alert_rule_id', 'started_at']);
            $table->index(['tenant_id', 'state', 'started_at']);
            $table->index(['tenant_id', 'sensor_id', 'started_at']);
            $table->index(['tenant_id', 'started_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('alerts');
    }
};
