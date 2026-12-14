<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sensors', function (Blueprint $table) {
            $table->json('mapped_edge_codes')->nullable();
        });
        Schema::table('route_sessions', function (Blueprint $table) {
            $table->foreignUuid('gate_node_id')->nullable()->constrained('parking_nodes')->nullOnDelete();
            $table->string('vehicle_type')->nullable()->change();
            $table->decimal('vehicle_length_m', 6, 2)->nullable()->change();
            $table->decimal('vehicle_width_m', 6, 2)->nullable()->change();
            $table->timestampTz('expires_at')->nullable();
            $table->string('planning_status')->default('WAITING_FOR_MEASUREMENT');
        });
        Schema::table('route_revisions', function (Blueprint $table) {
            $table->string('selected_slot_code')->nullable();
            $table->decimal('total_cost_m', 10, 2)->nullable();
        });
        DB::statement('CREATE UNIQUE INDEX route_sessions_pending_gate_unique ON route_sessions (gate_node_id) WHERE ended_at IS NULL AND vehicle_length_m IS NULL');
        DB::statement('CREATE UNIQUE INDEX route_sessions_active_slot_unique ON route_sessions (selected_slot_id) WHERE ended_at IS NULL');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX route_sessions_pending_gate_unique');
        DB::statement('DROP INDEX route_sessions_active_slot_unique');
        // The original schema cannot represent sessions awaiting dimensions.
        DB::table('route_sessions')->whereNull('vehicle_length_m')->update([
            'ended_at' => now(),
            'vehicle_type' => 'UNKNOWN',
            'vehicle_length_m' => 0,
            'vehicle_width_m' => 0,
        ]);
        Schema::table('route_sessions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('gate_node_id');
            $table->dropColumn(['expires_at', 'planning_status']);
            $table->string('vehicle_type')->nullable(false)->change();
            $table->decimal('vehicle_length_m', 6, 2)->nullable(false)->change();
            $table->decimal('vehicle_width_m', 6, 2)->nullable(false)->change();
        });
        Schema::table('route_revisions', fn (Blueprint $table) => $table->dropColumn(['selected_slot_code', 'total_cost_m']));
        Schema::table('sensors', fn (Blueprint $table) => $table->dropColumn('mapped_edge_codes'));
    }
};
