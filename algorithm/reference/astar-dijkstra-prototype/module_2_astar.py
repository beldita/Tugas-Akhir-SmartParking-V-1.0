from parking_core import (
    ROAD_NODE_COORDS,
    edge_distance,
    get_vehicle,
    load_parking_map,
    reserve_slot_for_vehicle,
    save_path_result,
    save_vehicle_route_snapshot,
    slot_supports_vehicle,
    update_vehicle_runtime,
)


ENTRANCE_NODE = "Entrance"


def manhattan_distance(from_node, to_node):
    start = ROAD_NODE_COORDS.get(from_node, [0, 0])
    target = ROAD_NODE_COORDS.get(to_node, [0, 0])
    return abs(start[0] - target[0]) + abs(start[1] - target[1])


def estimate_access_cost(anchor_node, map_data):
    if anchor_node == "N2":
        return edge_distance(map_data, "Entrance", "N2")
    if anchor_node == "N3":
        return edge_distance(map_data, "Entrance", "N3")
    if anchor_node == "N4":
        return edge_distance(map_data, "Entrance", "N2") + edge_distance(
            map_data, "N2", "N4"
        )
    if anchor_node == "N5":
        return edge_distance(map_data, "Entrance", "N3") + edge_distance(
            map_data, "N3", "N5"
        )
    return manhattan_distance(ENTRANCE_NODE, anchor_node)


def score_slot(vehicle, slot_name, slot_info, map_data):
    anchor_node = slot_info["anchor_node"]
    vehicle_length = float(vehicle["length_m"])
    vehicle_width = float(vehicle["width_m"])
    slot_length_gap = max(slot_info["length"] - vehicle_length, 0)
    slot_width_gap = max(slot_info["width"] - vehicle_width, 0)
    occupancy_penalty = 1000 if slot_info.get("reserved_by_vehicle_id") else 0

    g_cost = estimate_access_cost(anchor_node, map_data)
    h_cost = manhattan_distance(vehicle["entry_node"], anchor_node)
    fit_penalty = round(slot_length_gap + slot_width_gap, 2)
    score = round(g_cost + h_cost + fit_penalty + occupancy_penalty, 2)

    return {
        "slot_id": slot_name,
        "anchor_node": anchor_node,
        "slot_type": slot_info["slot_type"],
        "slot_length": float(slot_info["length"]),
        "slot_width": float(slot_info["width"]),
        "g_cost": g_cost,
        "h_cost": h_cost,
        "fit_penalty": fit_penalty,
        "score": score,
        "reserved_by_vehicle_id": slot_info.get("reserved_by_vehicle_id"),
    }


def slot_can_fit_vehicle(slot_info, vehicle):
    vehicle_length = float(vehicle["length_m"])
    vehicle_width = float(vehicle["width_m"])
    return (
        vehicle_length <= float(slot_info["length"])
        and vehicle_width <= float(slot_info["width"])
    )


def slot_size_preference(slot_type, vehicle_type):
    """Prefer the smallest compatible slot before optimizing route cost."""
    preference = {
        "SMALL": {"SMALL": 0, "MEDIUM": 1, "LARGE": 2},
        "MEDIUM": {"MEDIUM": 0, "LARGE": 1},
        "LARGE": {"LARGE": 0},
    }
    return preference.get(vehicle_type, {}).get(slot_type, 99)


def build_slot_audit(slot_name, slot_info, *, status, reason, vehicle=None, map_data=None):
    audit = {
        "slot_id": slot_name,
        "slot_type": slot_info["slot_type"],
        "anchor_node": slot_info["anchor_node"],
        "slot_length": float(slot_info["length"]),
        "slot_width": float(slot_info["width"]),
        "occupied": slot_info["occupied"],
        "reserved_by_vehicle_id": slot_info.get("reserved_by_vehicle_id"),
        "status": status,
        "reason": reason,
    }
    if vehicle and map_data and status == "CANDIDATE":
        audit.update(score_slot(vehicle, slot_name, slot_info, map_data))
    return audit


def astar_engine(vehicle_id=None, vehicle=None, map_data=None):
    print("\n--- Modul 2: A* Slot Selection Engine ---")
    if vehicle_id:
        vehicle = get_vehicle(vehicle_id)
    if not vehicle:
        raise ValueError("Vehicle data is required for A* processing.")

    map_data = map_data or load_parking_map()
    nodes = map_data["nodes"]
    candidate_slots = []
    slot_audit = []

    update_vehicle_runtime(vehicle["vehicle_id"], status="PLANNING")

    for slot_name, slot_info in nodes.items():
        if slot_info["occupied"] != 0:
            slot_audit.append(
                build_slot_audit(
                    slot_name,
                    slot_info,
                    status="REJECTED",
                    reason="occupied",
                )
            )
            continue
        reserved_by = slot_info.get("reserved_by_vehicle_id")
        if reserved_by and reserved_by != vehicle["vehicle_id"]:
            slot_audit.append(
                build_slot_audit(
                    slot_name,
                    slot_info,
                    status="REJECTED",
                    reason="reserved_by_other_vehicle",
                )
            )
            continue
        if not slot_supports_vehicle(slot_info["slot_type"], vehicle["vehicle_type"]):
            slot_audit.append(
                build_slot_audit(
                    slot_name,
                    slot_info,
                    status="REJECTED",
                    reason="incompatible_vehicle_type",
                )
            )
            continue
        if not slot_can_fit_vehicle(slot_info, vehicle):
            slot_audit.append(
                build_slot_audit(
                    slot_name,
                    slot_info,
                    status="REJECTED",
                    reason="vehicle_dimensions_exceed_slot",
                )
            )
            continue
        candidate = score_slot(vehicle, slot_name, slot_info, map_data)
        candidate["slot_size_preference"] = slot_size_preference(
            slot_info["slot_type"], vehicle["vehicle_type"]
        )
        candidate_slots.append(candidate)
        slot_audit.append(
            build_slot_audit(
                slot_name,
                slot_info,
                status="CANDIDATE",
                reason="compatible_and_empty",
                vehicle=vehicle,
                map_data=map_data,
            )
        )

    candidate_slots.sort(
        key=lambda item: (
            item["slot_size_preference"],
            item["score"],
            item["fit_penalty"],
            item["slot_id"],
        )
    )
    slot_audit.sort(
        key=lambda item: (
            0 if item["status"] == "CANDIDATE" else 1,
            item.get("score", float("inf")),
            item["slot_id"],
        )
    )

    if candidate_slots:
        selected = None
        for candidate in candidate_slots:
            if reserve_slot_for_vehicle(candidate["slot_id"], vehicle["vehicle_id"]):
                selected = candidate
                break

        if not selected:
            message = "Semua kandidat slot sudah direservasi kendaraan lain."
            update_vehicle_runtime(
                vehicle["vehicle_id"],
                status="FAILED",
                message=message,
            )
            result = {
                "status": "FAILED",
                "vehicle": vehicle,
                "selected_slot": None,
                "slot_candidates": candidate_slots,
                "slot_audit": slot_audit,
                "astar_score": None,
                "planned_route_nodes": [],
                "active_route_nodes": [],
                "route_edges": [],
                "total_cost": 0,
                "reroute_count": 0,
                "blocked_edges": [],
                "current_location": {"node": vehicle.get("entry_node", ENTRANCE_NODE)},
                "location_history": [],
                "message": message,
            }
            save_path_result(result)
            return result

        message = (
            f"Kendaraan {vehicle['vehicle_id']} tipe {vehicle['vehicle_type']} "
            f"diarahkan ke slot {selected['slot_id']}."
        )
        update_vehicle_runtime(
            vehicle["vehicle_id"],
            status="PLANNING",
            selected_slot=selected["slot_id"],
            current_node=vehicle.get("entry_node", ENTRANCE_NODE),
            message=message,
        )
        save_vehicle_route_snapshot(
            vehicle["vehicle_id"],
            route_kind="PLANNED",
            route_status="SUCCESS",
            total_cost=0,
            route_nodes=[],
            route_edges=[],
            blocked_edges=[],
            slot_candidates=candidate_slots,
            astar_score=selected["score"],
            selected_slot=selected["slot_id"],
        )
        result = {
            "status": "SUCCESS",
            "vehicle": vehicle,
            "selected_slot": selected["slot_id"],
            "slot_candidates": candidate_slots,
            "slot_audit": slot_audit,
            "astar_score": selected["score"],
            "planned_route_nodes": [],
            "active_route_nodes": [],
            "route_edges": [],
            "total_cost": 0,
            "reroute_count": 0,
            "blocked_edges": [],
            "current_location": {"node": vehicle.get("entry_node", ENTRANCE_NODE)},
            "location_history": [],
            "message": message,
        }
    else:
        message = "Tidak ada slot kosong yang kompatibel dan cukup besar untuk kendaraan."
        update_vehicle_runtime(
            vehicle["vehicle_id"],
            status="FAILED",
            current_node=vehicle.get("entry_node", ENTRANCE_NODE),
            message=message,
        )
        save_vehicle_route_snapshot(
            vehicle["vehicle_id"],
            route_kind="PLANNED",
            route_status="FAILED",
            total_cost=0,
            route_nodes=[],
            route_edges=[],
            blocked_edges=[],
            slot_candidates=[],
            astar_score=None,
            selected_slot=None,
        )
        result = {
            "status": "FAILED",
            "vehicle": vehicle,
            "selected_slot": None,
            "slot_candidates": [],
            "slot_audit": slot_audit,
            "astar_score": None,
            "planned_route_nodes": [],
            "active_route_nodes": [],
            "route_edges": [],
            "total_cost": 0,
            "reroute_count": 0,
            "blocked_edges": [],
            "current_location": {"node": vehicle.get("entry_node", ENTRANCE_NODE)},
            "location_history": [],
            "message": message,
        }

    save_path_result(result)
    print(result["message"])
    return result


if __name__ == "__main__":
    astar_engine()
