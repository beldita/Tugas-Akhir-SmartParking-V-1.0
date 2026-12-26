import heapq

from parking_core import (
    build_graph,
    build_route_edges,
    get_blocked_edges,
    get_vehicle,
    load_parking_map,
    load_sensor_state,
    make_edge_id,
    save_path_result,
    save_vehicle_route_snapshot,
    update_vehicle_runtime,
)


def dijkstra(start, target, map_data, blocked_edges=None):
    graph = build_graph(map_data, blocked_edges=blocked_edges)
    queue = [(0, start, [])]
    visited = set()

    while queue:
        cost, node, path = heapq.heappop(queue)
        if node in visited:
            continue
        visited.add(node)
        path = path + [node]

        if node == target:
            return cost, path

        for neighbor, weight in graph.get(node, {}).items():
            if neighbor not in visited:
                heapq.heappush(queue, (cost + weight, neighbor, path))

    return None, []


def run_dijkstra(vehicle_id, start_node=None, selected_slot=None, map_data=None, sensor_state=None):
    print("\n--- Modul 3: Dijkstra Route Engine ---")
    vehicle = get_vehicle(vehicle_id)
    if not vehicle:
        raise ValueError(f"Vehicle {vehicle_id} not found.")

    map_data = map_data or load_parking_map()
    sensor_state = sensor_state or load_sensor_state()
    target_node = selected_slot or vehicle["selected_slot"]
    if not target_node:
        return {
            "status": "FAILED",
            "vehicle": vehicle,
            "message": "Kendaraan belum memiliki slot target.",
        }

    current_start = start_node or vehicle["current_node"] or vehicle["entry_node"]
    valid_nodes = set(map_data["road_nodes"])
    if current_start not in valid_nodes:
        message = f"Node awal {current_start} tidak valid untuk routing."
        update_vehicle_runtime(
            vehicle_id,
            status="FAILED",
            current_node=current_start,
            message=message,
        )
        result = {
            "status": "FAILED",
            "vehicle": vehicle,
            "selected_slot": target_node,
            "planned_route_nodes": [],
            "active_route_nodes": [],
            "route_edges": [],
            "total_cost": 0,
            "reroute_count": vehicle["reroute_count"],
            "blocked_edges": [],
            "current_location": {"node": current_start},
            "location_history": [],
            "message": message,
        }
        save_path_result(result)
        print(message)
        return result
    blocked_edges = get_blocked_edges(sensor_state)
    cost, route_nodes = dijkstra(
        current_start, target_node, map_data, blocked_edges=blocked_edges
    )

    if not route_nodes:
        message = (
            f"Tidak ada rute dari {current_start} ke slot {target_node} karena jalur terblokir."
        )
        update_vehicle_runtime(
            vehicle_id,
            status="FAILED",
            current_node=current_start,
            message=message,
        )
        save_vehicle_route_snapshot(
            vehicle_id,
            route_kind="ACTIVE",
            route_status="FAILED",
            total_cost=0,
            route_nodes=[],
            route_edges=[],
            blocked_edges=blocked_edges,
            slot_candidates=[],
            astar_score=None,
            selected_slot=target_node,
        )
        result = {
            "status": "FAILED",
            "vehicle": vehicle,
            "selected_slot": target_node,
            "planned_route_nodes": [],
            "active_route_nodes": [],
            "route_edges": [],
            "total_cost": 0,
            "reroute_count": vehicle["reroute_count"],
            "blocked_edges": blocked_edges,
            "current_location": {"node": current_start},
            "location_history": [],
            "message": message,
        }
        save_path_result(result)
        print(message)
        return result

    route_edges = build_route_edges(route_nodes)
    message = f"Rute tercepat dari {current_start} ke slot {target_node} berhasil dihitung."
    update_vehicle_runtime(
        vehicle_id,
        status="MOVING",
        current_node=current_start,
        current_edge=None,
        progress_on_edge=0,
        message=message,
    )
    save_vehicle_route_snapshot(
        vehicle_id,
        route_kind="ACTIVE",
        route_status="SUCCESS",
        total_cost=cost,
        route_nodes=route_nodes,
        route_edges=route_edges,
        blocked_edges=blocked_edges,
        slot_candidates=[],
        astar_score=None,
        selected_slot=target_node,
    )
    result = {
        "status": "SUCCESS",
        "vehicle": vehicle,
        "selected_slot": target_node,
        "planned_route_nodes": route_nodes,
        "active_route_nodes": route_nodes,
        "route_edges": route_edges,
        "total_cost": cost,
        "reroute_count": vehicle["reroute_count"],
        "blocked_edges": blocked_edges,
        "current_location": {"node": current_start, "status": "MOVING"},
        "location_history": [],
        "message": message,
    }
    save_path_result(result)
    print(message)
    return result


def route_requires_reroute(route_nodes, blocked_edges):
    route_edge_ids = {
        make_edge_id(route_nodes[index], route_nodes[index + 1])
        for index in range(len(route_nodes) - 1)
    }
    return any(edge_id in route_edge_ids for edge_id in blocked_edges)


if __name__ == "__main__":
    raise SystemExit("Run via main.py or API.")
