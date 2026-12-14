from engine import vehicle_input
from engine import slot_selection
from engine import route_planning
from engine.parking_state import (
    append_vehicle_history,
    get_blocked_edges,
    get_vehicle,
    get_vehicle_route_snapshot,
    list_processable_vehicles,
    load_parking_map,
    load_sensor_state,
    mark_slot_occupied,
    release_slot,
    release_vehicle_reservations,
    save_path_result,
    save_vehicle_state,
    sync_json_snapshots,
    update_vehicle_runtime,
    vehicle_to_state,
)


PROGRESS_STEPS = (0.25, 0.5, 0.75, 1.0)


def refresh_snapshots(vehicle_id):
    snapshot = get_vehicle_route_snapshot(vehicle_id)
    save_path_result(snapshot)
    vehicle = get_vehicle(vehicle_id)
    if vehicle:
        save_vehicle_state(vehicle_to_state(vehicle))
    sync_json_snapshots()
    return snapshot


def initialize_vehicle_history(vehicle):
    append_vehicle_history(
        vehicle["vehicle_id"],
        node_id=vehicle["entry_node"],
        progress=0,
        movement_status="QUEUED",
        reason="Vehicle entered active queue.",
    )


def reroute_from_current_node(vehicle_id, current_node):
    return route_planning.run_dijkstra(vehicle_id, start_node=current_node)


def simulate_vehicle_movement(vehicle_id, runtime_hook=None):
    map_data = load_parking_map()
    vehicle = get_vehicle(vehicle_id)
    result = get_vehicle_route_snapshot(vehicle_id)
    route_nodes = list(result.get("active_route_nodes", []))

    if len(route_nodes) < 2:
        update_vehicle_runtime(
            vehicle_id,
            status="FAILED",
            message="Rute tidak valid untuk dijalankan.",
        )
        release_vehicle_reservations(vehicle_id)
        return refresh_snapshots(vehicle_id)

    current_index = 0
    while current_index < len(route_nodes) - 1:
        vehicle = get_vehicle(vehicle_id)
        from_node = route_nodes[current_index]
        to_node = route_nodes[current_index + 1]
        edge_id = f"{from_node}->{to_node}"

        sensor_state = load_sensor_state()
        blocked_edges = get_blocked_edges(sensor_state)
        if edge_id in blocked_edges:
            reroute_count = vehicle["reroute_count"] + 1
            update_vehicle_runtime(
                vehicle_id,
                status="REROUTING",
                current_node=from_node,
                current_edge=None,
                progress_on_edge=0,
                reroute_count=reroute_count,
                message=f"Edge {edge_id} terblokir, sistem melakukan reroute.",
            )
            append_vehicle_history(
                vehicle_id,
                node_id=from_node,
                movement_status="REROUTING",
                reason=f"Blocked edge {edge_id}",
            )
            rerouted = reroute_from_current_node(vehicle_id, from_node)
            if rerouted["status"] != "SUCCESS":
                release_vehicle_reservations(vehicle_id)
                return refresh_snapshots(vehicle_id)
            route_nodes = list(rerouted["active_route_nodes"])
            current_index = 0
            continue

        update_vehicle_runtime(
            vehicle_id,
            status="MOVING",
            current_node=from_node,
            current_edge=edge_id,
            progress_on_edge=0,
            message=f"Kendaraan bergerak dari {from_node} ke {to_node}.",
        )

        for progress in PROGRESS_STEPS:
            update_vehicle_runtime(
                vehicle_id,
                current_node=from_node,
                current_edge=edge_id,
                progress_on_edge=progress,
            )
            append_vehicle_history(
                vehicle_id,
                node_id=from_node,
                edge_id=edge_id,
                progress=progress,
                movement_status="MOVING",
            )
            if runtime_hook is not None:
                runtime_hook(
                    {
                        "vehicle_id": vehicle_id,
                        "from_node": from_node,
                        "to_node": to_node,
                        "edge_id": edge_id,
                        "progress": progress,
                    }
                )

        update_vehicle_runtime(
            vehicle_id,
            current_node=to_node,
            current_edge=None,
            progress_on_edge=0,
            message=f"Kendaraan tiba di node {to_node}.",
        )
        append_vehicle_history(
            vehicle_id,
            node_id=to_node,
            movement_status="ARRIVED_NODE",
            reason="Reached next node.",
        )
        refresh_snapshots(vehicle_id)

        sensor_state = load_sensor_state()
        blocked_edges = get_blocked_edges(sensor_state)
        remaining_route = route_nodes[current_index + 1 :]
        if route_planning.route_requires_reroute(remaining_route, blocked_edges):
            reroute_count = get_vehicle(vehicle_id)["reroute_count"] + 1
            update_vehicle_runtime(
                vehicle_id,
                status="REROUTING",
                current_node=to_node,
                reroute_count=reroute_count,
                message="Sensor mendeteksi jalur depan terblokir, reroute dijalankan.",
            )
            append_vehicle_history(
                vehicle_id,
                node_id=to_node,
                movement_status="REROUTING",
                reason="Future route blocked",
            )
            rerouted = reroute_from_current_node(vehicle_id, to_node)
            if rerouted["status"] != "SUCCESS":
                release_vehicle_reservations(vehicle_id)
                return refresh_snapshots(vehicle_id)
            route_nodes = list(rerouted["active_route_nodes"])
            current_index = 0
            continue

        current_index += 1

    vehicle = get_vehicle(vehicle_id)
    mark_slot_occupied(vehicle["selected_slot"], vehicle_id)
    update_vehicle_runtime(
        vehicle_id,
        status="ARRIVED",
        current_node=vehicle["selected_slot"],
        current_edge=None,
        progress_on_edge=0,
        message=f"Kendaraan {vehicle_id} berhasil parkir di slot {vehicle['selected_slot']}.",
    )
    append_vehicle_history(
        vehicle_id,
        node_id=vehicle["selected_slot"],
        movement_status="PARKED",
        reason="Vehicle arrived at target slot.",
    )
    return refresh_snapshots(vehicle_id)


def process_vehicle(vehicle_id, runtime_hook=None):
    vehicle = get_vehicle(vehicle_id)
    if not vehicle:
        raise ValueError(f"Vehicle {vehicle_id} not found.")

    if vehicle["status"] == "QUEUED":
        initialize_vehicle_history(vehicle)

    selection = slot_selection.astar_engine(vehicle_id=vehicle_id)
    if selection["status"] != "SUCCESS":
        release_vehicle_reservations(vehicle_id)
        return refresh_snapshots(vehicle_id)

    route = route_planning.run_dijkstra(vehicle_id)
    if route["status"] != "SUCCESS":
        release_vehicle_reservations(vehicle_id)
        return refresh_snapshots(vehicle_id)

    return simulate_vehicle_movement(vehicle_id, runtime_hook=runtime_hook)


def process_active_queue(limit=50, runtime_hook=None):
    results = []
    for vehicle in list_processable_vehicles(limit=limit):
        results.append(process_vehicle(vehicle["vehicle_id"], runtime_hook=runtime_hook))
    return results


def run_simulation(mode="AUTO", vehicle_payload=None, runtime_hook=None):
    print("=== STARTING SMART PARKING ENGINE ===")
    vehicle = vehicle_input.update_parking_system(
        mode=mode,
        vehicle_payload=vehicle_payload,
    )
    result = process_vehicle(vehicle["vehicle_id"], runtime_hook=runtime_hook)
    print(result["message"])
    print("=== SIMULASI SELESAI ===")
    return result


if __name__ == "__main__":
    run_simulation()
