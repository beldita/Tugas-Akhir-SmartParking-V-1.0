import json
import os
from urllib.error import URLError
from urllib.request import urlopen

from engine import vehicle_input
from engine import slot_selection
from engine import route_planning
import streamlit as st

from engine import workflow
from interfaces.api_validation import validate_vehicle_payload
from engine.parking_state import (
    build_system_state,
    get_vehicle_route_snapshot,
    load_parking_map,
    load_sensor_state,
    release_vehicle_reservations,
    reset_database,
    save_parking_map,
    save_sensor_state,
    utc_now,
    update_vehicle_runtime,
)


st.set_page_config(page_title="Smart Parking Dashboard", layout="wide")

try:
    from streamlit_autorefresh import st_autorefresh

    st_autorefresh(interval=2000, key="datarefresh")
except ImportError:
    pass


API_BASE_URL = os.environ.get("SMART_PARKING_API_URL", "http://127.0.0.1:8080")
DEFAULT_EMPTY_SLOTS = ["E"]
LARGE_VEHICLE_LENGTH_THRESHOLD = 5.0


def infer_vehicle_width_from_length(length_m):
    if length_m >= LARGE_VEHICLE_LENGTH_THRESHOLD:
        return 3.0, "BESAR", "LARGE"
    return 2.0, "KECIL", "SMALL"


def parse_decimal_input(value, default=None):
    if value is None:
        return default
    raw_value = str(value).strip().replace(",", ".")
    if not raw_value:
        return default
    return float(raw_value)


@st.cache_data(ttl=1)
def get_dashboard_data():
    try:
        with urlopen(f"{API_BASE_URL}/api/system/state", timeout=1.5) as response:
            return json.load(response), "api"
    except (URLError, TimeoutError, OSError):
        return build_system_state(), "database"


def get_slot_ids():
    return sorted(load_parking_map()["nodes"])


def get_valid_nodes():
    return sorted(load_parking_map()["road_nodes"])


def get_blockable_edge_ids():
    sensor_nodes = set(load_sensor_state()["node_sensors"])
    return [
        edge["edge_id"]
        for edge in load_parking_map()["edges"]
        if edge["from"] in sensor_nodes
    ]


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
        sensor["source"] = "dashboard"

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


def render_slot_cards(nodes):
    slot_items = list(nodes.items())
    for row in range(0, len(slot_items), 4):
        columns = st.columns(4)
        for offset in range(4):
            index = row + offset
            if index >= len(slot_items):
                continue
            slot_id, slot_info = slot_items[index]
            if slot_info["occupied"]:
                status = "Terisi"
                icon = "🔴"
            elif slot_info.get("reserved_by_vehicle_id"):
                status = "Reserved"
                icon = "🟠"
            else:
                status = "Kosong"
                icon = "🟢"

            with columns[offset]:
                st.metric(
                    label=f"Slot {slot_id}",
                    value=status,
                    delta=slot_info["slot_type"],
                )
                st.caption(
                    f"{icon} {slot_info['length']} m x {slot_info['width']} m | "
                    f"Anchor {slot_info['anchor_node']} | "
                    f"Reserved {slot_info.get('reserved_by_vehicle_id') or '-'}"
                )


def preview_astar(vehicle_payload):
    validation_error = validate_vehicle_payload(vehicle_payload)
    if validation_error:
        return None, validation_error

    vehicle = vehicle_input.update_parking_system(
        mode="MANUAL",
        vehicle_payload=vehicle_payload,
    )
    selection = slot_selection.astar_engine(vehicle_id=vehicle["vehicle_id"])
    return selection, None


def run_route(vehicle_id):
    route = route_planning.run_dijkstra(vehicle_id)
    if route["status"] != "SUCCESS":
        release_vehicle_reservations(vehicle_id)
        return workflow.refresh_snapshots(vehicle_id)
    return workflow.simulate_vehicle_movement(vehicle_id)


def render_astar_preview(preview):
    st.subheader("Preview A*")
    st.write(
        {
            "vehicle_id": (preview.get("vehicle") or {}).get("vehicle_id"),
            "status": preview.get("status"),
            "selected_slot": preview.get("selected_slot"),
            "astar_score": preview.get("astar_score"),
            "message": preview.get("message"),
        }
    )
    if preview.get("slot_candidates"):
        st.caption("Kandidat slot yang lolos seleksi")
        st.table(preview["slot_candidates"])
    rejected_rows = [
        row
        for row in preview.get("slot_audit", [])
        if row.get("status") == "REJECTED"
    ]
    if rejected_rows:
        st.caption("Slot yang ditolak")
        st.table(rejected_rows)


def render_route_result(result):
    st.subheader("Hasil Routing")
    st.write(
        {
            "vehicle_id": (result.get("vehicle") or {}).get("vehicle_id"),
            "status": result.get("status"),
            "selected_slot": result.get("selected_slot"),
            "total_cost": result.get("total_cost"),
            "blocked_edges": result.get("blocked_edges", []),
            "message": result.get("message"),
        }
    )
    if result.get("active_route_nodes"):
        st.info(" -> ".join(result["active_route_nodes"]))
    if result.get("location_history"):
        st.caption("Riwayat pergerakan")
        st.table(result["location_history"][-15:])


st.title("Smart Parking Control Tower")

control_col, live_col = st.columns([1.1, 1.4])

with control_col:
    st.subheader("Scenario Runner")
    if st.button("Reset Database ke Baseline", use_container_width=True):
        reset_database()
        st.session_state.pop("preview_result", None)
        st.session_state.pop("last_vehicle_id", None)
        st.success("State database dikembalikan ke baseline.")

    with st.form("scenario_form", clear_on_submit=False):
        slot_ids = get_slot_ids()
        valid_nodes = get_valid_nodes()
        edge_ids = get_blockable_edge_ids()

        vehicle_id = st.text_input("ID kendaraan", value="SIM-WEB-01")
        entry_node = st.selectbox(
            "Node masuk",
            options=valid_nodes,
            index=valid_nodes.index("Entrance") if "Entrance" in valid_nodes else 0,
        )
        length_raw = st.text_input("Panjang kendaraan (meter)", value="4,5")
        empty_slots = st.multiselect(
            "Slot yang dibuat kosong",
            options=slot_ids,
            default=DEFAULT_EMPTY_SLOTS,
        )
        blocked_edges = st.multiselect(
            "Blocked edges",
            options=edge_ids,
            default=[],
        )
        preview_only = st.checkbox(
            "Hanya preview A* dulu",
            value=True,
        )
        submitted = st.form_submit_button("Jalankan Skenario", use_container_width=True)

    if submitted:
        try:
            length_m = parse_decimal_input(length_raw)
        except ValueError:
            st.error("Panjang kendaraan harus numerik. Koma diperbolehkan, misalnya 4,9.")
            length_m = None

        if length_m is not None:
            width_m, category_label, vehicle_type = infer_vehicle_width_from_length(length_m)
            vehicle_payload = {
                "vehicle_id": vehicle_id.strip() or "SIM-WEB-01",
                "entry_node": entry_node,
                "length_m": length_m,
                "width_m": width_m,
                "vehicle_type": vehicle_type,
                "source": "streamlit-dashboard",
            }

            reset_database()
            configure_slots(empty_slots)
            configure_blocked_edges(blocked_edges)

            selection, validation_error = preview_astar(vehicle_payload)
            if validation_error:
                st.error(validation_error["message"])
                st.json(validation_error)
            elif not selection:
                st.error("Preview A* tidak menghasilkan data.")
            else:
                st.session_state["preview_result"] = selection
                st.session_state["last_vehicle_id"] = vehicle_payload["vehicle_id"]
                st.info(
                    f"Kategori kendaraan: {category_label}/{vehicle_type} | "
                    f"Lebar otomatis: {width_m} m"
                )
                if not preview_only and selection["status"] == "SUCCESS":
                    result = run_route(vehicle_payload["vehicle_id"])
                    st.session_state["preview_result"] = get_vehicle_route_snapshot(
                        vehicle_payload["vehicle_id"]
                    )
                    st.session_state["route_result"] = result

    preview = st.session_state.get("preview_result")
    if preview:
        render_astar_preview(preview)

        if (
            preview.get("status") == "SUCCESS"
            and st.session_state.get("last_vehicle_id")
            and st.button("Lanjutkan Dijkstra dan Gerakkan Kendaraan", use_container_width=True)
        ):
            result = run_route(st.session_state["last_vehicle_id"])
            st.session_state["route_result"] = result
            st.session_state["preview_result"] = get_vehicle_route_snapshot(
                st.session_state["last_vehicle_id"]
            )

    route_result = st.session_state.get("route_result")
    if route_result:
        render_route_result(route_result)

with live_col:
    state, source_mode = get_dashboard_data()
    parking_map = state["parking_map"]
    latest_result = state["latest_path_result"]
    latest_vehicle_state = state["latest_vehicle_state"]
    sensor_state = state["sensor_state"]
    vehicles_active = state.get("vehicles_active", [])

    st.caption(
        f"Sumber data: {source_mode.upper()} | Graph {state.get('graph_version')} | Refresh 2 detik"
    )
    render_slot_cards(parking_map["nodes"])

    st.divider()
    left, right = st.columns([1.2, 1])

    with left:
        st.subheader("Kendaraan Aktif")
        if vehicles_active:
            st.table(vehicles_active)
        else:
            st.write("Tidak ada kendaraan aktif.")

        st.subheader("Snapshot Route Terakhir")
        st.write(
            {
                "vehicle_id": (latest_result.get("vehicle") or {}).get("vehicle_id"),
                "status": latest_result.get("status"),
                "selected_slot": latest_result.get("selected_slot"),
                "total_cost": latest_result.get("total_cost"),
                "reroute_count": latest_result.get("reroute_count"),
                "blocked_edges": latest_result.get("blocked_edges", []),
            }
        )
        if latest_result.get("slot_candidates"):
            st.subheader("Kandidat Slot A* Terakhir")
            st.table(latest_result["slot_candidates"])
        if latest_result.get("active_route_nodes"):
            st.info(" -> ".join(latest_result["active_route_nodes"]))
        else:
            st.warning(latest_result.get("message", "Belum ada rute aktif."))

    with right:
        st.subheader("Lokasi Kendaraan Terakhir")
        st.write(latest_result.get("current_location") or latest_vehicle_state)

        st.subheader("Riwayat Pergerakan")
        history = latest_result.get("location_history", [])
        if history:
            st.table(history[-15:])
        else:
            st.write("Belum ada histori perjalanan.")

    st.divider()
    st.subheader("Status Sensor Persimpangan")
    sensor_rows = []
    for node_id, sensor in sensor_state.get("node_sensors", {}).items():
        sensor_rows.append(
            {
                "node_id": node_id,
                "status": sensor.get("status"),
                "freshness": sensor.get("freshness"),
                "blocked_edges": ", ".join(sensor.get("blocked_edges", [])),
                "last_seen_at": sensor.get("last_seen_at"),
                "source": sensor.get("source"),
            }
        )

    if sensor_rows:
        st.table(sensor_rows)
    else:
        st.write("Belum ada data sensor.")
