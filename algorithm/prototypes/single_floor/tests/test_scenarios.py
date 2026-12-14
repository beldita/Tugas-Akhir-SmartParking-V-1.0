import json

from engine import vehicle_input
from engine import slot_selection
from engine import route_planning
from interfaces.api_validation import validate_sensor_payload, validate_vehicle_payload
from engine.parking_state import (
    get_vehicle_route_snapshot,
    ingest_sensor_event,
    load_parking_map,
    load_sensor_state,
    reset_database,
    save_parking_map,
    save_sensor_state,
    utc_now,
)


def reset_state():
    reset_database()


def configure_slots(empty_slots):
    map_data = load_parking_map()
    for slot_id, slot_info in map_data["nodes"].items():
        slot_info["occupied"] = 0 if slot_id in empty_slots else 1
        slot_info["reserved_by_vehicle_id"] = None
    save_parking_map(map_data)


def configure_blocked_edges(blocked_edges):
    sensor_state = load_sensor_state()
    for sensor in sensor_state["node_sensors"].values():
        sensor["status"] = "CLEAR"
        sensor["blocked_edges"] = []
        sensor["observed_at"] = utc_now()
        sensor["received_at"] = utc_now()
        sensor["freshness"] = "FRESH"
        sensor["source"] = "test"

    for edge_id in blocked_edges:
        from_node = edge_id.split("->", 1)[0]
        if from_node not in sensor_state["node_sensors"]:
            continue
        sensor = sensor_state["node_sensors"][from_node]
        sensor["status"] = "BLOCKED"
        sensor["blocked_edges"].append(edge_id)

    save_sensor_state(sensor_state)


def queue_vehicle(vehicle_id, *, entry_node="Entrance", length_m=4.5, width_m=2.0):
    return vehicle_input.update_parking_system(
        mode="MANUAL",
        vehicle_payload={
            "vehicle_id": vehicle_id,
            "entry_node": entry_node,
            "length_m": length_m,
            "width_m": width_m,
            "source": "test",
        },
    )


def scenario_small_vehicle_prefers_e_over_a():
    reset_state()
    configure_slots(["A", "E"])
    queue_vehicle("TEST-SMALL-E", length_m=2.0, width_m=2.0)
    selection = slot_selection.astar_engine(vehicle_id="TEST-SMALL-E")
    return {
        "scenario": "small_vehicle_prefers_e_over_a",
        "status": selection["status"],
        "selected_slot": selection["selected_slot"],
        "candidate_order": [item["slot_id"] for item in selection["slot_candidates"]],
        "candidate_scores": {
            item["slot_id"]: item["score"] for item in selection["slot_candidates"]
        },
    }


def scenario_invalid_entry_node_rejected():
    reset_state()
    return {
        "scenario": "invalid_entry_node_rejected",
        "vehicle_error": validate_vehicle_payload(
            {
                "vehicle_id": "BAD-NODE-01",
                "entry_node": "2",
                "length_m": 4.5,
                "width_m": 2.0,
            }
        ),
    }


def scenario_route_blocked_after_astar():
    reset_state()
    configure_slots(["A"])
    configure_blocked_edges(["Entrance->N2", "Entrance->N3"])
    queue_vehicle("TEST-BLOCKED-01", length_m=5.5, width_m=3.0)
    selection = slot_selection.astar_engine(vehicle_id="TEST-BLOCKED-01")
    route = route_planning.run_dijkstra("TEST-BLOCKED-01")
    return {
        "scenario": "route_blocked_after_astar",
        "selection_status": selection["status"],
        "selected_slot": selection["selected_slot"],
        "route_status": route["status"],
        "blocked_edges": route["blocked_edges"],
        "message": route["message"],
    }


def scenario_vehicle_longer_than_max_slot_fails():
    reset_state()
    configure_slots(["A", "B", "C", "D", "E", "F", "G", "H"])
    queue_vehicle("TEST-TOO-LONG-01", length_m=5.6, width_m=3.0)
    selection = slot_selection.astar_engine(vehicle_id="TEST-TOO-LONG-01")
    return {
        "scenario": "vehicle_longer_than_max_slot_fails",
        "status": selection["status"],
        "selected_slot": selection["selected_slot"],
        "candidate_count": len(selection["slot_candidates"]),
        "message": selection["message"],
    }


def scenario_slot_release_clears_reservation():
    reset_state()
    configure_slots(["A"])
    queue_vehicle("TEST-RELEASE-01", length_m=5.2, width_m=3.0)
    first_selection = slot_selection.astar_engine(vehicle_id="TEST-RELEASE-01")

    map_data = load_parking_map()
    map_data["nodes"]["A"]["occupied"] = 0
    map_data["nodes"]["A"]["reserved_by_vehicle_id"] = None
    save_parking_map(map_data)

    queue_vehicle("TEST-RELEASE-02", length_m=5.2, width_m=3.0)
    second_selection = slot_selection.astar_engine(vehicle_id="TEST-RELEASE-02")
    return {
        "scenario": "slot_release_clears_reservation",
        "first_selected_slot": first_selection["selected_slot"],
        "second_selected_slot": second_selection["selected_slot"],
        "second_status": second_selection["status"],
    }


def scenario_invalid_payloads():
    reset_state()
    vehicle_error = validate_vehicle_payload(
        {
            "vehicle_id": "BAD-01",
            "length_m": "abc",
            "width_m": 20,
            "entry_node": "ZZZ",
        }
    )
    sensor_error = validate_sensor_payload(
        {
            "sensor_id": "BAD-SENSOR",
            "status": "BROKEN",
            "blocked_edges": ["BAD->EDGE"],
            "observed_at": "not-a-date",
        }
    )
    return {
        "scenario": "invalid_payloads",
        "vehicle_error_code": vehicle_error["error_code"],
        "sensor_error_code": sensor_error["error_code"],
    }


def scenario_stale_sensor():
    reset_state()
    ingest_sensor_event(
        {
            "sensor_id": "S-N2",
            "sensor_type": "INTERSECTION_OBSTACLE",
            "node_id": "N2",
            "status": "BLOCKED",
            "blocked_edges": ["N2->N4"],
            "source": "test",
            "observed_at": "2026-08-29T00:00:00+00:00",
        }
    )
    sensor_state = load_sensor_state()
    return {
        "scenario": "stale_sensor",
        "freshness": sensor_state["node_sensors"]["N2"]["freshness"],
        "status": sensor_state["node_sensors"]["N2"]["status"],
    }


def scenario_route_snapshot_after_success():
    reset_state()
    configure_slots(["E"])
    queue_vehicle("TEST-SNAPSHOT-01", length_m=2.0, width_m=2.0)
    selection = slot_selection.astar_engine(vehicle_id="TEST-SNAPSHOT-01")
    route = route_planning.run_dijkstra("TEST-SNAPSHOT-01")
    snapshot = get_vehicle_route_snapshot("TEST-SNAPSHOT-01")
    return {
        "scenario": "route_snapshot_after_success",
        "selection_status": selection["status"],
        "route_status": route["status"],
        "selected_slot": snapshot["selected_slot"],
        "active_route_nodes": snapshot["active_route_nodes"],
    }


def run_all():
    summaries = [
        scenario_small_vehicle_prefers_e_over_a(),
        scenario_invalid_entry_node_rejected(),
        scenario_route_blocked_after_astar(),
        scenario_vehicle_longer_than_max_slot_fails(),
        scenario_slot_release_clears_reservation(),
        scenario_invalid_payloads(),
        scenario_stale_sensor(),
        scenario_route_snapshot_after_success(),
    ]

    assert summaries[0]["status"] == "SUCCESS"
    assert summaries[0]["selected_slot"] == "E"
    assert summaries[1]["vehicle_error"]["error_code"] == "INVALID_VEHICLE_PAYLOAD"
    assert summaries[2]["selection_status"] == "SUCCESS"
    assert summaries[2]["route_status"] == "FAILED"
    assert summaries[3]["status"] == "FAILED"
    assert summaries[3]["candidate_count"] == 0
    assert summaries[4]["first_selected_slot"] == "A"
    assert summaries[4]["second_selected_slot"] == "A"
    assert summaries[4]["second_status"] == "SUCCESS"
    assert summaries[5]["vehicle_error_code"] == "INVALID_VEHICLE_PAYLOAD"
    assert summaries[5]["sensor_error_code"] == "INVALID_SENSOR_PAYLOAD"
    assert summaries[6]["freshness"] == "STALE"
    assert summaries[7]["selection_status"] == "SUCCESS"
    assert summaries[7]["route_status"] == "SUCCESS"
    assert summaries[7]["active_route_nodes"][0] == "Entrance"
    assert summaries[7]["active_route_nodes"][-1] == summaries[7]["selected_slot"]

    return {"summaries": summaries}


if __name__ == "__main__":
    print(json.dumps(run_all(), indent=4))
