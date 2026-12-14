import random
import time

from engine import workflow
from engine import vehicle_input
from engine import slot_selection
from engine import route_planning
from interfaces.api_validation import validate_vehicle_payload
from engine.parking_state import (
    get_blocked_edges,
    ingest_sensor_event,
    load_parking_map,
    load_sensor_state,
    make_edge_id,
    release_vehicle_reservations,
    reset_database,
    save_parking_map,
    save_sensor_state,
    utc_now,
    update_vehicle_runtime,
)


SIMULATION_EDGES = [
    make_edge_id("Entrance", "N2"),
    make_edge_id("Entrance", "N3"),
    make_edge_id("N2", "N4"),
    make_edge_id("N3", "N5"),
    make_edge_id("N4", "N5"),
    make_edge_id("N4", "N6"),
    make_edge_id("N5", "N7"),
]

DEFAULT_EMPTY_SLOTS = ["E"]
LARGE_VEHICLE_LENGTH_THRESHOLD = 5.0


def infer_vehicle_width_from_length(length_m):
    if length_m >= LARGE_VEHICLE_LENGTH_THRESHOLD:
        return 3.0, "LARGE", "BESAR"
    return 2.0, "SMALL", "KECIL"


def prompt_float(label, default=None):
    while True:
        suffix = f" [{default}]" if default is not None else ""
        raw_value = input(f"{label}{suffix}: ").strip().replace(",", ".")
        if not raw_value and default is not None:
            return float(default)
        try:
            value = float(raw_value)
        except ValueError:
            print("[INPUT] Masukkan angka yang valid.")
            continue
        if value <= 0:
            print("[INPUT] Nilai harus lebih dari 0.")
            continue
        return value


def prompt_int(label, default=None, minimum=1):
    while True:
        suffix = f" [{default}]" if default is not None else ""
        raw_value = input(f"{label}{suffix}: ").strip()
        if not raw_value and default is not None:
            return int(default)
        try:
            value = int(raw_value)
        except ValueError:
            print("[INPUT] Masukkan bilangan bulat yang valid.")
            continue
        if value < minimum:
            print(f"[INPUT] Nilai minimal {minimum}.")
            continue
        return value


def prompt_yes_no(label, default=True):
    default_hint = "Y/n" if default else "y/N"
    while True:
        raw_value = input(f"{label} [{default_hint}]: ").strip().lower()
        if not raw_value:
            return default
        if raw_value in {"y", "yes"}:
            return True
        if raw_value in {"n", "no"}:
            return False
        print("[INPUT] Jawab dengan y atau n.")


def parse_csv_values(raw_value):
    return [item.strip() for item in raw_value.split(",") if item.strip()]


def get_valid_nodes():
    return sorted(load_parking_map()["road_nodes"])


def get_slot_ids():
    return sorted(load_parking_map()["nodes"])


def get_edge_ids():
    return sorted(edge["edge_id"] for edge in load_parking_map()["edges"])


def get_blockable_edge_ids():
    sensor_nodes = set(load_sensor_state()["node_sensors"])
    return [
        edge_id
        for edge_id in get_edge_ids()
        if edge_id.split("->", 1)[0] in sensor_nodes
    ]


def prompt_entry_node():
    valid_nodes = get_valid_nodes()
    default = "Entrance"
    while True:
        entry_node = input(f"Node masuk [{default}]: ").strip() or default
        if entry_node in valid_nodes:
            return entry_node
        print(
            "[INPUT] Node masuk tidak valid. Pilihan yang tersedia:",
            ", ".join(valid_nodes),
        )


def prompt_slot_list(label, default_slots=None):
    valid_slots = get_slot_ids()
    default_text = ",".join(default_slots or [])
    while True:
        raw_value = input(f"{label} [{default_text}]: ").strip()
        slots = parse_csv_values(raw_value) if raw_value else list(default_slots or [])
        invalid = [slot for slot in slots if slot not in valid_slots]
        if invalid:
            print(
                "[INPUT] Slot tidak valid:",
                ", ".join(invalid),
                "| slot tersedia:",
                ", ".join(valid_slots),
            )
            continue
        return slots


def prompt_blocked_edges():
    valid_edges = get_blockable_edge_ids()
    print("[INPUT] Edge yang tersedia untuk diblok:")
    print("  " + ", ".join(valid_edges))
    while True:
        raw_value = input("Blocked edges (pisahkan dengan koma) []: ").strip()
        edges = parse_csv_values(raw_value)
        invalid = [edge for edge in edges if edge not in valid_edges]
        if invalid:
            print(
                "[INPUT] Edge tidak valid:",
                ", ".join(invalid),
            )
            continue
        return edges


def get_slots_by_status():
    map_data = load_parking_map()
    occupied = [
        slot_id for slot_id, info in map_data["nodes"].items() if info["occupied"] == 1
    ]
    empty = [
        slot_id for slot_id, info in map_data["nodes"].items() if info["occupied"] == 0
    ]
    return occupied, empty


def release_random_car():
    occupied, _ = get_slots_by_status()
    if not occupied:
        return None

    slot_id = random.choice(occupied)
    map_data = load_parking_map()
    map_data["nodes"][slot_id]["occupied"] = 0
    map_data["nodes"][slot_id]["reserved_by_vehicle_id"] = None
    save_parking_map(map_data)
    print(f"[EVENT] Slot {slot_id} dikosongkan.")
    return slot_id


def configure_parking_slots(empty_slots):
    map_data = load_parking_map()
    for slot_id, slot_info in map_data["nodes"].items():
        slot_info["occupied"] = 0 if slot_id in empty_slots else 1
        slot_info["reserved_by_vehicle_id"] = None
    save_parking_map(map_data)
    print(
        "[SCENARIO] Slot kosong:",
        ", ".join(empty_slots) if empty_slots else "tidak ada",
    )


def configure_sensor_obstacles(blocked_edges):
    sensor_state = load_sensor_state()
    for sensor in sensor_state["node_sensors"].values():
        sensor["status"] = "CLEAR"
        sensor["blocked_edges"] = []
        sensor["observed_at"] = utc_now()
        sensor["received_at"] = utc_now()
        sensor["freshness"] = "FRESH"
        sensor["source"] = "simulator"

    for edge_id in blocked_edges:
        from_node = edge_id.split("->", 1)[0]
        if from_node not in sensor_state["node_sensors"]:
            continue
        sensor = sensor_state["node_sensors"][from_node]
        sensor["status"] = "BLOCKED"
        sensor["blocked_edges"].append(edge_id)
        sensor["observed_at"] = utc_now()
        sensor["received_at"] = utc_now()

    save_sensor_state(sensor_state)
    print(
        "[SCENARIO] Blocked edges:",
        ", ".join(blocked_edges) if blocked_edges else "tidak ada",
    )


def randomize_obstacle():
    sensor_state = load_sensor_state()
    for sensor in sensor_state["node_sensors"].values():
        sensor["status"] = "CLEAR"
        sensor["blocked_edges"] = []
        sensor["observed_at"] = utc_now()
        sensor["received_at"] = utc_now()
        sensor["freshness"] = "FRESH"

    blocked_edge = None
    if random.random() < 0.5:
        blocked_edge = random.choice(SIMULATION_EDGES)
        from_node = blocked_edge.split("->", 1)[0]
        sensor = sensor_state["node_sensors"][from_node]
        sensor["status"] = "BLOCKED"
        sensor["blocked_edges"] = [blocked_edge]
        sensor["source"] = "simulator"
        sensor["observed_at"] = utc_now()
        sensor["received_at"] = utc_now()

    save_sensor_state(sensor_state)
    if blocked_edge:
        print(f"[EVENT] Hambatan terdeteksi pada {blocked_edge}.")
    else:
        print("[EVENT] Semua jalur utama CLEAR.")
    return blocked_edge


def runtime_obstacle_hook(step_context):
    if step_context["progress"] != 0.5:
        return
    if random.random() >= 0.25:
        return

    sensor_state = load_sensor_state()
    edge_id = random.choice(SIMULATION_EDGES)
    from_node = edge_id.split("->", 1)[0]
    sensor = sensor_state["node_sensors"][from_node]
    if edge_id in get_blocked_edges(sensor_state):
        return

    ingest_sensor_event(
        {
            "sensor_id": sensor["sensor_id"],
            "sensor_type": sensor["sensor_type"],
            "node_id": from_node,
            "status": "BLOCKED",
            "blocked_edges": [edge_id],
            "source": "runtime_hook",
            "observed_at": utc_now(),
        }
    )
    print(f"[RUNTIME] Hambatan baru muncul pada {edge_id}.")


def build_random_vehicle(vehicle_number=1):
    vehicle_type = random.choice(["SMALL", "LARGE"])
    if vehicle_type == "SMALL":
        length_m = round(random.uniform(4.0, 4.99), 2)
        width_m = 2.0
    else:
        length_m = round(random.uniform(5.0, 5.5), 2)
        width_m = 3.0

    return {
        "vehicle_id": f"SIM-{vehicle_number:02d}-{random.randint(1000, 9999)}",
        "entry_node": "Entrance",
        "length_m": length_m,
        "width_m": width_m,
        "source": "simulator",
    }


def build_custom_vehicle(vehicle_number=1):
    print(f"\n[INPUT] Kendaraan custom #{vehicle_number}")
    vehicle_id = input(f"ID kendaraan [SIM-CUSTOM-{vehicle_number:02d}]: ").strip()
    if not vehicle_id:
        vehicle_id = f"SIM-CUSTOM-{vehicle_number:02d}"
    entry_node = prompt_entry_node()
    length_m = prompt_float("Panjang kendaraan (meter)", default=4.5)
    width_m, inferred_type, inferred_label = infer_vehicle_width_from_length(length_m)
    print(
        "[INPUT] Lebar kendaraan diisi otomatis:",
        f"{width_m} m (kelas {inferred_label}/{inferred_type} berdasarkan panjang, ambang besar >= {LARGE_VEHICLE_LENGTH_THRESHOLD} m).",
    )
    return {
        "vehicle_id": vehicle_id,
        "entry_node": entry_node,
        "length_m": length_m,
        "width_m": width_m,
        "source": "simulator-custom",
    }


def build_deterministic_scenario(vehicle_payload):
    print("\n[INPUT] Konfigurasi skenario parkir")
    print("[INPUT] Slot tersedia:", ", ".join(get_slot_ids()))
    empty_slots = prompt_slot_list(
        "Slot yang ingin dibuat kosong (pisahkan dengan koma)",
        default_slots=DEFAULT_EMPTY_SLOTS,
    )
    blocked_edges = prompt_blocked_edges()
    return {
        "vehicle": vehicle_payload,
        "empty_slots": empty_slots,
        "blocked_edges": blocked_edges,
    }


def apply_deterministic_scenario(scenario):
    reset_database()
    configure_parking_slots(scenario["empty_slots"])
    configure_sensor_obstacles(scenario["blocked_edges"])


def print_slot_candidates(selection):
    candidates = selection.get("slot_candidates", [])
    slot_audit = selection.get("slot_audit", [])

    print("\n[ASTAR] Kandidat slot yang cocok:")
    if not candidates:
        print("  Tidak ada slot kompatibel yang tersedia.")
    else:
        for index, candidate in enumerate(candidates, start=1):
            print(
                f"  {index}. slot={candidate['slot_id']} "
                f"type={candidate['slot_type']} "
                f"anchor={candidate['anchor_node']} "
                f"score={candidate['score']} "
                f"fit_penalty={candidate['fit_penalty']}"
            )
        print(f"[ASTAR] Slot terpilih: {selection.get('selected_slot')}")

    rejected = [item for item in slot_audit if item["status"] == "REJECTED"]
    if rejected:
        print("[ASTAR] Slot yang ditolak:")
        for item in rejected:
            print(
                f"  - slot={item['slot_id']} "
                f"type={item['slot_type']} "
                f"reason={item['reason']}"
            )


def print_route_preview(route_result):
    blocked_edges = route_result.get("blocked_edges", [])
    if route_result["status"] != "SUCCESS":
        print(f"[DIJKSTRA] {route_result['message']}")
        return
    print("[DIJKSTRA] Route nodes:", " -> ".join(route_result["active_route_nodes"]))
    print("[DIJKSTRA] Total cost:", route_result["total_cost"])
    print(
        "[DIJKSTRA] Blocked edges yang dipertimbangkan:",
        ", ".join(blocked_edges) if blocked_edges else "tidak ada",
    )


def run_simulation_with_slot_check(vehicle_payload, runtime_hook=None):
    print("=== STARTING SMART PARKING ENGINE ===")
    validation_error = validate_vehicle_payload(vehicle_payload)
    if validation_error:
        print("[SIMULATOR] Payload kendaraan tidak valid:", validation_error)
        print("=== SIMULASI SELESAI ===")
        return {
            "status": "FAILED",
            "selected_slot": None,
            "slot_candidates": [],
            "slot_audit": [],
            "message": validation_error["message"],
        }

    vehicle = vehicle_input.update_parking_system(
        mode="MANUAL",
        vehicle_payload=vehicle_payload,
    )
    selection = slot_selection.astar_engine(vehicle_id=vehicle["vehicle_id"])
    print_slot_candidates(selection)

    if selection["status"] != "SUCCESS":
        print(selection["message"])
        print("=== SIMULASI SELESAI ===")
        return selection

    proceed = prompt_yes_no(
        f"Lanjutkan hitung rute dan gerakkan kendaraan ke slot {selection['selected_slot']}?",
        default=True,
    )
    if not proceed:
        release_vehicle_reservations(vehicle["vehicle_id"])
        update_vehicle_runtime(
            vehicle["vehicle_id"],
            status="CANCELLED",
            selected_slot=None,
            message="Preview slot selesai. Rute belum dijalankan.",
        )
        result = workflow.refresh_snapshots(vehicle["vehicle_id"])
        print("[SIMULATOR] Rute dibatalkan. Hanya preview slot yang dijalankan.")
        print("=== SIMULASI SELESAI ===")
        return result

    route = route_planning.run_dijkstra(vehicle["vehicle_id"])
    print_route_preview(route)
    if route["status"] != "SUCCESS":
        release_vehicle_reservations(vehicle["vehicle_id"])
        result = workflow.refresh_snapshots(vehicle["vehicle_id"])
        print(result["message"])
        print("=== SIMULASI SELESAI ===")
        return result

    result = workflow.simulate_vehicle_movement(
        vehicle["vehicle_id"],
        runtime_hook=runtime_hook,
    )
    print(result["message"])
    print("=== SIMULASI SELESAI ===")
    return result


def run_deterministic_simulator(
    iterations=1,
    sleep_seconds=1,
    vehicle_builder=None,
    preview_slot_first=True,
):
    print("=== SIMULATOR SMART PARKING DIMULAI ===")
    vehicle_builder = vehicle_builder or build_custom_vehicle
    for iteration in range(1, iterations + 1):
        vehicle_payload = vehicle_builder(iteration)
        scenario = build_deterministic_scenario(vehicle_payload)
        apply_deterministic_scenario(scenario)
        if preview_slot_first:
            run_simulation_with_slot_check(
                scenario["vehicle"],
                runtime_hook=runtime_obstacle_hook,
            )
        else:
            workflow.run_simulation(
                mode="MANUAL",
                vehicle_payload=scenario["vehicle"],
                runtime_hook=runtime_obstacle_hook,
            )
        time.sleep(sleep_seconds)


def simulator_pro(iterations=3, sleep_seconds=1, vehicle_builder=None):
    print("=== SIMULATOR SMART PARKING DIMULAI ===")
    vehicle_builder = vehicle_builder or build_random_vehicle
    for iteration in range(1, iterations + 1):
        if random.random() < 0.3:
            release_random_car()

        randomize_obstacle()
        vehicle_payload = vehicle_builder(iteration)
        workflow.run_simulation(
            mode="MANUAL",
            vehicle_payload=vehicle_payload,
            runtime_hook=runtime_obstacle_hook,
        )
        time.sleep(sleep_seconds)


def run_interactive_simulator():
    deterministic_mode = prompt_yes_no(
        "Gunakan mode uji deterministic?",
        default=True,
    )
    use_custom_vehicle = prompt_yes_no(
        "Gunakan input ukuran kendaraan manual?",
        default=True,
    )
    preview_slot_first = prompt_yes_no(
        "Cek slot yang cocok dulu sebelum jalankan rute?",
        default=True,
    )
    iterations = prompt_int("Jumlah iterasi simulasi", default=1, minimum=1)
    sleep_seconds = prompt_float("Jeda antar iterasi (detik)", default=1)

    if deterministic_mode:
        vehicle_builder = build_custom_vehicle if use_custom_vehicle else build_random_vehicle
        run_deterministic_simulator(
            iterations=iterations,
            sleep_seconds=sleep_seconds,
            vehicle_builder=vehicle_builder,
            preview_slot_first=preview_slot_first,
        )
        return

    if use_custom_vehicle:
        custom_vehicles = [
            build_custom_vehicle(index)
            for index in range(1, iterations + 1)
        ]

        def vehicle_builder(iteration):
            return custom_vehicles[iteration - 1]

        if preview_slot_first:
            for iteration in range(1, iterations + 1):
                if random.random() < 0.3:
                    release_random_car()
                randomize_obstacle()
                run_simulation_with_slot_check(
                    vehicle_builder(iteration),
                    runtime_hook=runtime_obstacle_hook,
                )
                time.sleep(sleep_seconds)
            return

        simulator_pro(
            iterations=iterations,
            sleep_seconds=sleep_seconds,
            vehicle_builder=vehicle_builder,
        )
        return

    if preview_slot_first:
        for iteration in range(1, iterations + 1):
            if random.random() < 0.3:
                release_random_car()
            randomize_obstacle()
            run_simulation_with_slot_check(
                build_random_vehicle(iteration),
                runtime_hook=runtime_obstacle_hook,
            )
            time.sleep(sleep_seconds)
        return

    simulator_pro(iterations=iterations, sleep_seconds=sleep_seconds)


if __name__ == "__main__":
    run_interactive_simulator()
