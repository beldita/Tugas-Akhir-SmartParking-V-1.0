from .routing import Edge, Node, astar, dijkstra
from .schemas import RoutePlanRequest
from .slot_selection import (
    manhattan_distance,
    slot_score,
    slot_size_preference,
    slot_supports_vehicle,
)


def plan_route(request: RoutePlanRequest):
    nodes = {node.id: Node(node.id, node.x, node.y) for node in request.nodes}
    edges = [Edge(edge.id, edge.source, edge.target, edge.distance_m, edge.active) for edge in request.edges]
    blocked = set(request.blocked_edge_ids)
    vehicle = request.vehicle
    origin = nodes[request.origin_node_id]
    ranked = []
    for slot in request.slots:
        if request.target_slot_id is not None and slot.id != request.target_slot_id:
            continue
        if slot.status != "AVAILABLE" or vehicle.length_m > slot.length_m or vehicle.width_m > slot.width_m:
            continue
        if slot.vehicle_types and vehicle.vehicle_type not in slot.vehicle_types:
            continue

        use_prototype_score = slot.slot_type is not None and vehicle.vehicle_type in {"SMALL", "MEDIUM", "LARGE"}
        if use_prototype_score and not slot_supports_vehicle(slot.slot_type, vehicle.vehicle_type):
            continue

        if request.target_slot_id is None:
            access_cost, _ = astar(origin.id, slot.anchor_node_id, nodes, edges, blocked)
        else:
            access_cost, _, _ = dijkstra(origin.id, slot.anchor_node_id, edges, blocked)
        if access_cost is None:
            continue
        destination = slot.destination_node_id or slot.anchor_node_id
        if destination != slot.anchor_node_id:
            destination_cost, _, _ = dijkstra(origin.id, destination, edges, blocked)
            if destination_cost is None:
                continue

        priority, score, fit_penalty = 0, access_cost, 0
        if use_prototype_score:
            anchor = nodes[slot.anchor_node_id]
            heuristic = manhattan_distance((origin.x, origin.y), (anchor.x, anchor.y))
            score, fit_penalty = slot_score(
                access_cost, heuristic, slot.length_m, slot.width_m,
                vehicle.length_m, vehicle.width_m, slot.reserved_for_vehicle,
            )
            priority = slot_size_preference(slot.slot_type, vehicle.vehicle_type)
        candidate = {
            "slot_id": slot.id,
            "anchor_node_id": slot.anchor_node_id,
            "destination_node_id": destination,
            "astar_score": score,
        }
        ranked.append(((priority, score, fit_penalty, slot.id), candidate))

    ranked.sort(key=lambda item: item[0])
    candidates = [candidate for _, candidate in ranked]
    result = {
        "status": "NO_ROUTE",
        "topology_revision": request.topology_revision,
        "candidates": candidates,
        "blocked_edge_ids": sorted(blocked),
    }
    if not candidates:
        return {**result, "message": "No compatible, reachable parking slot is available."}

    winner = candidates[0]
    cost, route_nodes, route_edges = dijkstra(origin.id, winner["destination_node_id"], edges, blocked)
    if cost is None:
        return result
    return {
        **result,
        "status": "SUCCESS",
        "selected_slot_id": winner["slot_id"],
        "astar_score": winner["astar_score"],
        "route": {"nodes": route_nodes, "edge_ids": route_edges, "total_cost_m": cost},
    }
