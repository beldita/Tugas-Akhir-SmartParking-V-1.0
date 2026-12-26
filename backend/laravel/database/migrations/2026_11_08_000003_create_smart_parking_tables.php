<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('parking_topology_revisions', function (Blueprint $t) {
            $t->id();
            $t->string('code')->unique();
            $t->boolean('is_active')->default(false);
            $t->timestamps();
        });
        foreach (['parking_floors', 'parking_nodes', 'parking_edges', 'parking_slots', 'parking_sensors'] as $table) {
            Schema::create($table, function (Blueprint $t) {
                $t->id();
                $t->foreignId('topology_revision_id')->constrained('parking_topology_revisions')->cascadeOnDelete();
                if ($t->getTable() === 'parking_floors') {
                    $t->string('code');
                    $t->string('name');
                    $t->unsignedSmallInteger('level');
                } elseif ($t->getTable() === 'parking_nodes') {
                    $t->string('code');
                    $t->string('floor_code');
                    $t->decimal('x', 8, 2);
                    $t->decimal('y', 8, 2);
                } elseif ($t->getTable() === 'parking_edges') {
                    $t->string('code');
                    $t->string('source_code');
                    $t->string('target_code');
                    $t->decimal('distance_m', 8, 2);
                    $t->boolean('is_active')->default(true);
                } elseif ($t->getTable() === 'parking_slots') {
                    $t->string('code');
                    $t->string('floor_code');
                    $t->string('anchor_node_code');
                    $t->string('status')->default('AVAILABLE');
                    $t->json('vehicle_types')->nullable();
                    $t->decimal('length_m', 5, 2);
                    $t->decimal('width_m', 5, 2);
                } else {
                    $t->string('code');
                    $t->string('sensor_type');
                    $t->string('node_code')->nullable();
                    $t->string('slot_code')->nullable();
                } $t->timestamps();
            });
        }
        Schema::create('sensor_events', function (Blueprint $t) {
            $t->id();
            $t->uuid('event_id')->unique();
            $t->string('sensor_code');
            $t->string('status');
            $t->json('blocked_edge_codes')->nullable();
            $t->timestampTz('observed_at');
            $t->timestampTz('received_at');
            $t->timestamps();
        });
        Schema::create('sensor_state_periods', function (Blueprint $t) {
            $t->id();
            $t->string('sensor_code');
            $t->string('status');
            $t->json('blocked_edge_codes')->nullable();
            $t->timestampTz('observed_at');
            $t->timestampTz('ended_at')->nullable();
            $t->timestamps();
        });
        Schema::create('route_sessions', function (Blueprint $t) {
            $t->id();
            $t->uuid('public_token')->unique();
            $t->foreignId('topology_revision_id')->constrained('parking_topology_revisions');
            $t->string('vehicle_type');
            $t->decimal('vehicle_length_m', 5, 2);
            $t->decimal('vehicle_width_m', 5, 2);
            $t->string('origin_node_code');
            $t->string('selected_slot_code')->nullable();
            $t->string('status')->default('ACTIVE');
            $t->timestamps();
        });
        Schema::create('route_revisions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('route_session_id')->constrained()->cascadeOnDelete();
            $t->unsignedInteger('revision_number');
            $t->string('selected_slot_code')->nullable();
            $t->json('route_nodes')->nullable();
            $t->json('route_edge_codes')->nullable();
            $t->decimal('total_cost_m', 10, 2)->nullable();
            $t->json('blocked_edge_codes')->nullable();
            $t->string('status');
            $t->timestamps();
            $t->unique(['route_session_id', 'revision_number']);
        });
    }

    public function down(): void
    {
        foreach (['route_revisions', 'route_sessions', 'sensor_state_periods', 'sensor_events', 'parking_sensors', 'parking_slots', 'parking_edges', 'parking_nodes', 'parking_floors', 'parking_topology_revisions'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
