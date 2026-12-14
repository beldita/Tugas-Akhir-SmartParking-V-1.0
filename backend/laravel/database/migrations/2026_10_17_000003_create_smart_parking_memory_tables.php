<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('topology_revisions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('version')->unique();
            $table->json('metadata')->nullable();
            $table->timestampTz('activated_at')->nullable();
            $table->timestampsTz();
        });

        Schema::create('parking_floors', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('code')->unique();
            $table->string('name');
            $table->unsignedSmallInteger('level');
            $table->timestampsTz();
        });

        Schema::create('parking_nodes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('floor_id')->constrained('parking_floors')->cascadeOnDelete();
            $table->string('code')->unique();
            $table->string('type');
            $table->decimal('x', 10, 2);
            $table->decimal('y', 10, 2);
            $table->timestampsTz();
        });

        Schema::create('parking_edges', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('code')->unique();
            $table->foreignUuid('from_node_id')->constrained('parking_nodes')->cascadeOnDelete();
            $table->foreignUuid('to_node_id')->constrained('parking_nodes')->cascadeOnDelete();
            $table->decimal('distance_m', 10, 2);
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
        });

        Schema::create('parking_slots', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('code')->unique();
            $table->foreignUuid('anchor_node_id')->constrained('parking_nodes')->cascadeOnDelete();
            $table->string('status')->default('AVAILABLE');
            $table->json('vehicle_types')->nullable();
            $table->decimal('length_m', 6, 2);
            $table->decimal('width_m', 6, 2);
            $table->timestampsTz();
        });

        Schema::create('sensors', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('code')->unique();
            $table->string('type');
            $table->foreignUuid('node_id')->nullable()->constrained('parking_nodes')->nullOnDelete();
            $table->foreignUuid('slot_id')->nullable()->constrained('parking_slots')->nullOnDelete();
            $table->timestampsTz();
        });

        Schema::create('sensor_events', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('event_id')->unique();
            $table->foreignUuid('sensor_id')->constrained('sensors')->cascadeOnDelete();
            $table->string('status');
            $table->json('blocked_edge_codes')->nullable();
            $table->timestampTz('observed_at');
            $table->timestampTz('received_at');
            $table->string('source');
            $table->json('payload');
            $table->timestampsTz();
            $table->index(['sensor_id', 'observed_at']);
        });

        Schema::create('sensor_state_periods', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('sensor_id')->constrained('sensors')->cascadeOnDelete();
            $table->foreignUuid('event_id')->nullable()->constrained('sensor_events')->nullOnDelete();
            $table->string('status');
            $table->json('blocked_edge_codes')->nullable();
            $table->timestampTz('valid_from');
            $table->timestampTz('valid_until')->nullable();
            $table->timestampsTz();
            $table->index(['sensor_id', 'valid_from']);
        });

        Schema::create('route_sessions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('public_token')->unique();
            $table->foreignUuid('topology_revision_id')->constrained('topology_revisions');
            $table->foreignUuid('current_node_id')->nullable()->constrained('parking_nodes')->nullOnDelete();
            $table->foreignUuid('selected_slot_id')->nullable()->constrained('parking_slots')->nullOnDelete();
            $table->string('vehicle_type');
            $table->decimal('vehicle_length_m', 6, 2);
            $table->decimal('vehicle_width_m', 6, 2);
            $table->timestampTz('ended_at')->nullable();
            $table->timestampsTz();
        });

        Schema::create('route_revisions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('route_session_id')->constrained('route_sessions')->cascadeOnDelete();
            $table->unsignedInteger('revision_no');
            $table->string('status');
            $table->string('reason')->nullable();
            $table->foreignUuid('topology_revision_id')->constrained('topology_revisions');
            $table->timestampTz('sensor_state_at');
            $table->json('route_node_codes');
            $table->json('route_edge_codes');
            $table->json('blocked_edge_codes');
            $table->timestampsTz();
            $table->unique(['route_session_id', 'revision_no']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('route_revisions');
        Schema::dropIfExists('route_sessions');
        Schema::dropIfExists('sensor_state_periods');
        Schema::dropIfExists('sensor_events');
        Schema::dropIfExists('sensors');
        Schema::dropIfExists('parking_slots');
        Schema::dropIfExists('parking_edges');
        Schema::dropIfExists('parking_nodes');
        Schema::dropIfExists('parking_floors');
        Schema::dropIfExists('topology_revisions');
    }
};
