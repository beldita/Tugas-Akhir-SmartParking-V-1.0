import copy
import json
import os
import sys
from datetime import datetime, timedelta, timezone
from decimal import Decimal


BASE_PATH = os.path.dirname(os.path.abspath(__file__))
VENDOR_PATH = os.path.join(BASE_PATH, "vendor")
if VENDOR_PATH not in sys.path:
    sys.path.insert(0, VENDOR_PATH)

import psycopg
from psycopg.rows import dict_row


MAP_FILE = os.path.join(BASE_PATH, "parking_map.json")
INPUT_FILE = os.path.join(BASE_PATH, "system_input.json")
PATH_FILE = os.path.join(BASE_PATH, "path_result.json")
SENSOR_FILE = os.path.join(BASE_PATH, "sensor_state.json")
VEHICLE_STATE_FILE = os.path.join(BASE_PATH, "vehicle_state.json")

DATABASE_URL = os.environ.get(
    "SMART_PARKING_DATABASE_URL",
    "postgresql://smartparking:smartparking@127.0.0.1:5432/smart_parking",
)
SENSOR_STALE_TIMEOUT_SECONDS = int(
    os.environ.get("SMART_PARKING_SENSOR_STALE_TIMEOUT_SECONDS", "15")
)
GRAPH_VERSION = "2026-08-29-layout-v1"
UNSET = object()


ROAD_NODE_COORDS = {
    "Entrance": [4, 0],
    "N2": [1, 2],
    "N3": [6, 2],
    "N4": [1, 5],
    "N5": [6, 5],
    "N6": [1, 8],
    "N7": [6, 8],
    "A": [1, 6],
    "B": [4, 6],
    "C": [6, 6],
    "D": [8, 6],
    "E": [1, 1],
    "F": [4, 1],
    "G": [6, 1],
    "H": [8, 1],
}


GRAPH_AUDIT_SPEC = [
    {
        "corridor_id": "entry-left-lane",
        "nodes": ["Entrance", "N2"],
        "distance_m": 5,
        "direction_mode": "TWO_WAY",
        "reason": "Akses masuk-keluar antara jalan masuk dan simpang kiri.",
    },
    {
        "corridor_id": "entry-right-lane",
        "nodes": ["Entrance", "N3"],
        "distance_m": 7,
        "direction_mode": "TWO_WAY",
        "reason": "Akses masuk-keluar antara jalan masuk dan simpang kanan.",
    },
    {
        "corridor_id": "left-vertical-lane",
        "nodes": ["N2", "N4"],
        "distance_m": 6,
        "direction_mode": "TWO_WAY",
        "reason": "Lajur vertikal blok kiri ke area slot A.",
    },
    {
        "corridor_id": "right-vertical-lane",
        "nodes": ["N3", "N5"],
        "distance_m": 8,
        "direction_mode": "TWO_WAY",
        "reason": "Lajur vertikal blok kanan ke area slot B/C/D.",
    },
    {
        "corridor_id": "cross-connector",
        "nodes": ["N4", "N5"],
        "distance_m": 8,
        "direction_mode": "TWO_WAY",
        "reason": "Jalur penghubung tengah antar area kiri dan kanan.",
    },
    {
        "corridor_id": "left-turnaround",
        "nodes": ["N4", "N6"],
        "distance_m": 7,
        "direction_mode": "TWO_WAY",
        "reason": "Putaran atas blok kiri sesuai denah.",
    },
    {
        "corridor_id": "right-turnaround",
        "nodes": ["N5", "N7"],
        "distance_m": 8,
        "direction_mode": "TWO_WAY",
        "reason": "Putaran atas blok kanan sesuai denah.",
    },
    {
        "corridor_id": "slot-a-access",
        "nodes": ["N4", "A"],
        "distance_m": 1,
        "direction_mode": "TWO_WAY",
        "reason": "Akses slot A dari node jangkar N4.",
    },
    {
        "corridor_id": "slot-b-access",
        "nodes": ["N5", "B"],
        "distance_m": 1,
        "direction_mode": "TWO_WAY",
        "reason": "Akses slot B dari node jangkar N5.",
    },
    {
        "corridor_id": "slot-c-access",
        "nodes": ["N5", "C"],
        "distance_m": 1,
        "direction_mode": "TWO_WAY",
        "reason": "Akses slot C dari node jangkar N5.",
    },
    {
        "corridor_id": "slot-d-access",
        "nodes": ["N5", "D"],
        "distance_m": 1,
        "direction_mode": "TWO_WAY",
        "reason": "Akses slot D dari node jangkar N5.",
    },
    {
        "corridor_id": "slot-e-access",
        "nodes": ["N2", "E"],
        "distance_m": 1,
        "direction_mode": "TWO_WAY",
        "reason": "Akses slot E dari node jangkar N2.",
    },
    {
        "corridor_id": "slot-f-access",
        "nodes": ["N3", "F"],
        "distance_m": 1,
        "direction_mode": "TWO_WAY",
        "reason": "Akses slot F dari node jangkar N3.",
    },
    {
        "corridor_id": "slot-g-access",
        "nodes": ["N3", "G"],
        "distance_m": 1,
        "direction_mode": "TWO_WAY",
        "reason": "Akses slot G dari node jangkar N3.",
    },
    {
        "corridor_id": "slot-h-access",
        "nodes": ["N3", "H"],
        "distance_m": 1,
        "direction_mode": "TWO_WAY",
        "reason": "Akses slot H dari node jangkar N3.",
    },
]


def build_edges_from_audit_spec():
    edges = []
    for corridor in GRAPH_AUDIT_SPEC:
        start_node, end_node = corridor["nodes"]
        distance = corridor["distance_m"]
        direction_mode = corridor["direction_mode"]

        edges.append(
            {
                "edge_id": f"{start_node}->{end_node}",
                "from": start_node,
                "to": end_node,
                "distance": distance,
                "is_active": True,
                "direction_type": direction_mode,
                "corridor_id": corridor["corridor_id"],
            }
        )

        if direction_mode == "TWO_WAY":
            edges.append(
                {
                    "edge_id": f"{end_node}->{start_node}",
                    "from": end_node,
                    "to": start_node,
                    "distance": distance,
                    "is_active": True,
                    "direction_type": direction_mode,
                    "corridor_id": corridor["corridor_id"],
                }
            )

    return edges


AUDITED_DEFAULT_EDGES = build_edges_from_audit_spec()


DEFAULT_MAP = {
    "metadata": {
        "name": "Smart Parking Layout",
        "updated_at": "",
        "graph_version": GRAPH_VERSION,
    },
    "nodes": {
        "A": {
            "occupied": 0,
            "width": 3.0,
            "length": 5.5,
            "slot_type": "LARGE",
            "anchor_node": "N4",
            "group": "individual",
        },
        "B": {
            "occupied": 1,
            "width": 2.8,
            "length": 4.8,
            "slot_type": "MEDIUM",
            "anchor_node": "N5",
            "group": "G1",
        },
        "C": {
            "occupied": 0,
            "width": 3.0,
            "length": 5.5,
            "slot_type": "LARGE",
            "anchor_node": "N5",
            "group": "G1",
        },
        "D": {
            "occupied": 1,
            "width": 2.8,
            "length": 4.8,
            "slot_type": "MEDIUM",
            "anchor_node": "N5",
            "group": "G1",
        },
        "E": {
            "occupied": 1,
            "width": 2.8,
            "length": 4.8,
            "slot_type": "MEDIUM",
            "anchor_node": "N2",
            "group": "individual",
        },
        "F": {
            "occupied": 0,
            "width": 3.0,
            "length": 5.5,
            "slot_type": "LARGE",
            "anchor_node": "N3",
            "group": "G2",
        },
        "G": {
            "occupied": 1,
            "width": 2.8,
            "length": 4.8,
            "slot_type": "MEDIUM",
            "anchor_node": "N3",
            "group": "G2",
        },
        "H": {
            "occupied": 1,
            "width": 3.0,
            "length": 5.5,
            "slot_type": "LARGE",
            "anchor_node": "N3",
            "group": "G2",
        },
    },
    "road_nodes": {
        node_id: {"coords": coords}
        for node_id, coords in ROAD_NODE_COORDS.items()
    },
    "edges": AUDITED_DEFAULT_EDGES,
}


DEFAULT_INPUT = {
    "vehicle_id": "VH-001",
    "entry_node": "Entrance",
    "timestamp": "",
    "length_m": 5.3,
    "width_m": 2.9,
    "vehicle_type": "LARGE",
    "source": "manual",
}


DEFAULT_PATH_RESULT = {
    "status": "IDLE",
    "vehicle": None,
    "selected_slot": None,
    "slot_candidates": [],
    "astar_score": None,
    "planned_route_nodes": [],
    "active_route_nodes": [],
    "route_edges": [],
    "total_cost": 0,
    "reroute_count": 0,
    "blocked_edges": [],
    "current_location": None,
    "location_history": [],
    "message": "Belum ada simulasi yang dijalankan.",
    "last_updated": "",
    "graph_version": GRAPH_VERSION,
}


DEFAULT_SENSOR_STATE = {
    "node_sensors": {
        node_id: {
            "sensor_id": f"S-{node_id}",
            "sensor_type": "INTERSECTION_OBSTACLE",
            "node_id": node_id,
            "edge_id": None,
            "status": "CLEAR",
            "blocked_edges": [],
            "observed_at": "",
            "received_at": "",
            "last_seen_at": "",
            "source": "system",
            "freshness": "FRESH",
        }
        for node_id in ("Entrance", "N2", "N3", "N4", "N5", "N6", "N7")
    },
    "manual_blocked_edges": [],
}


DEFAULT_VEHICLE_STATE = {
    "vehicle_id": None,
    "vehicle_type": None,
    "selected_slot": None,
    "movement_status": "IDLE",
    "current_node": None,
    "current_edge": None,
    "progress_on_edge": 0.0,
    "last_update_time": "",
    "location_history": [],
    "reroute_count": 0,
}


def utc_now():
    return datetime.now(timezone.utc).isoformat()


def parse_timestamp(value):
    if not value:
        return None
    if isinstance(value, datetime):
        return value
    return datetime.fromisoformat(value.replace("Z", "+00:00"))


def _read_json(path, default_data):
    if not os.path.exists(path):
        data = copy.deepcopy(default_data)
        if isinstance(data, dict):
            _stamp_default(data)
        _write_json(path, data)
        return data

    with open(path, "r", encoding="utf-8") as file:
        try:
            return json.load(file)
        except json.JSONDecodeError:
            data = copy.deepcopy(default_data)
            if isinstance(data, dict):
                _stamp_default(data)
            _write_json(path, data)
            return data


def _write_json(path, data):
    with open(path, "w", encoding="utf-8") as file:
        json.dump(json_ready(data), file, indent=4)


def _stamp_default(data):
    if "metadata" in data and isinstance(data["metadata"], dict):
        data["metadata"]["updated_at"] = utc_now()
    if "timestamp" in data and not data["timestamp"]:
        data["timestamp"] = utc_now()
    if "last_updated" in data and not data["last_updated"]:
        data["last_updated"] = utc_now()


def make_edge_id(from_node, to_node):
    return f"{from_node}->{to_node}"


def normalize_edge_id(edge_id):
    if isinstance(edge_id, dict):
        return make_edge_id(edge_id["from"], edge_id["to"])
    return edge_id


LARGE_VEHICLE_LENGTH_THRESHOLD = 5.0


def slot_type_for_dimensions(length_m, width_m):
    """Classify vehicles using the agreed length-only two-class rule."""
    return "LARGE" if float(length_m) >= LARGE_VEHICLE_LENGTH_THRESHOLD else "SMALL"


def classify_vehicle(length_m, width_m):
    vehicle_type = slot_type_for_dimensions(length_m, width_m)
    return {
        "vehicle_type": vehicle_type,
        "length_m": round(length_m, 2),
        "width_m": round(width_m, 2),
    }


def slot_supports_vehicle(slot_type, vehicle_type):
    compatibility = {
        "SMALL": {"SMALL"},
        "MEDIUM": {"SMALL", "MEDIUM"},
        # Large slots are reserved for large vehicles; small vehicles use
        # small or medium slots instead of consuming large capacity.
        "LARGE": {"LARGE"},
    }
    return vehicle_type in compatibility.get(slot_type, set())


def get_connection():
    return psycopg.connect(DATABASE_URL, row_factory=dict_row)


def ensure_database():
    with get_connection() as conn:
        with conn.cursor() as cur:
            cur.execute(
                """
                CREATE TABLE IF NOT EXISTS road_nodes (
                    node_id TEXT PRIMARY KEY,
                    x INTEGER NOT NULL,
                    y INTEGER NOT NULL,
                    layout_version TEXT NOT NULL
                );
                CREATE TABLE IF NOT EXISTS road_edges (
                    edge_id TEXT PRIMARY KEY,
                    from_node TEXT NOT NULL,
                    to_node TEXT NOT NULL,
                    distance_m NUMERIC NOT NULL,
                    is_active BOOLEAN NOT NULL DEFAULT TRUE,
                    direction_type TEXT NOT NULL DEFAULT 'ONE_WAY',
                    layout_version TEXT NOT NULL
                );
                CREATE TABLE IF NOT EXISTS parking_slots (
                    slot_id TEXT PRIMARY KEY,
                    occupied BOOLEAN NOT NULL DEFAULT FALSE,
                    reserved_by_vehicle_id TEXT NULL,
                    width_m NUMERIC NOT NULL,
                    length_m NUMERIC NOT NULL,
                    slot_type TEXT NOT NULL,
                    anchor_node TEXT NOT NULL,
                    slot_group TEXT NOT NULL,
                    updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
                );
                CREATE TABLE IF NOT EXISTS vehicles (
                    vehicle_id TEXT PRIMARY KEY,
                    entry_node TEXT NOT NULL,
                    length_m NUMERIC NOT NULL,
                    width_m NUMERIC NOT NULL,
                    vehicle_type TEXT NOT NULL,
                    source TEXT NOT NULL,
                    status TEXT NOT NULL,
                    selected_slot TEXT NULL,
                    current_node TEXT NULL,
                    current_edge TEXT NULL,
                    progress_on_edge NUMERIC NOT NULL DEFAULT 0,
                    reroute_count INTEGER NOT NULL DEFAULT 0,
                    message TEXT NOT NULL DEFAULT '',
                    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
                    updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
                );
                CREATE TABLE IF NOT EXISTS vehicle_routes (
                    id BIGSERIAL PRIMARY KEY,
                    vehicle_id TEXT NOT NULL,
                    route_kind TEXT NOT NULL,
                    route_status TEXT NOT NULL,
                    total_cost NUMERIC NOT NULL DEFAULT 0,
                    route_nodes JSONB NOT NULL DEFAULT '[]'::jsonb,
                    route_edges JSONB NOT NULL DEFAULT '[]'::jsonb,
                    blocked_edges JSONB NOT NULL DEFAULT '[]'::jsonb,
                    slot_candidates JSONB NOT NULL DEFAULT '[]'::jsonb,
                    astar_score NUMERIC NULL,
                    selected_slot TEXT NULL,
                    graph_version TEXT NOT NULL,
                    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
                );
                CREATE TABLE IF NOT EXISTS vehicle_location_history (
                    id BIGSERIAL PRIMARY KEY,
                    vehicle_id TEXT NOT NULL,
                    node_id TEXT NULL,
                    edge_id TEXT NULL,
                    progress NUMERIC NOT NULL DEFAULT 0,
                    movement_status TEXT NOT NULL,
                    reason TEXT NULL,
                    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
                );
                CREATE TABLE IF NOT EXISTS sensor_states (
                    sensor_id TEXT PRIMARY KEY,
                    sensor_type TEXT NOT NULL,
                    node_id TEXT NULL,
                    edge_id TEXT NULL,
                    status TEXT NOT NULL,
                    blocked_edges JSONB NOT NULL DEFAULT '[]'::jsonb,
                    observed_at TIMESTAMPTZ NULL,
                    received_at TIMESTAMPTZ NULL,
                    source TEXT NOT NULL,
                    freshness TEXT NOT NULL DEFAULT 'FRESH'
                );
                CREATE TABLE IF NOT EXISTS sensor_events (
                    id BIGSERIAL PRIMARY KEY,
                    sensor_id TEXT NOT NULL,
                    sensor_type TEXT NOT NULL,
                    node_id TEXT NULL,
                    edge_id TEXT NULL,
                    status TEXT NOT NULL,
                    blocked_edges JSONB NOT NULL DEFAULT '[]'::jsonb,
                    observed_at TIMESTAMPTZ NULL,
                    received_at TIMESTAMPTZ NOT NULL,
                    source TEXT NOT NULL,
                    sequence_no BIGINT NULL
                );
                CREATE TABLE IF NOT EXISTS system_config (
                    config_key TEXT PRIMARY KEY,
                    config_value JSONB NOT NULL
                );
                """
            )
            conn.commit()
    seed_database()


def sync_graph_layout_to_db():
    with get_connection() as conn:
        with conn.cursor() as cur:
            for node_id, node_data in DEFAULT_MAP["road_nodes"].items():
                cur.execute(
                    """
                    INSERT INTO road_nodes (node_id, x, y, layout_version)
                    VALUES (%s, %s, %s, %s)
                    ON CONFLICT (node_id) DO UPDATE SET
                        x = EXCLUDED.x,
                        y = EXCLUDED.y,
                        layout_version = EXCLUDED.layout_version
                    """,
                    (
                        node_id,
                        node_data["coords"][0],
                        node_data["coords"][1],
                        GRAPH_VERSION,
                    ),
                )

            cur.execute("DELETE FROM road_edges")
            for edge in DEFAULT_MAP["edges"]:
                cur.execute(
                    """
                    INSERT INTO road_edges (
                        edge_id, from_node, to_node, distance_m, is_active,
                        direction_type, layout_version
                    ) VALUES (%s, %s, %s, %s, %s, %s, %s)
                    """,
                    (
                        edge["edge_id"],
                        edge["from"],
                        edge["to"],
                        edge["distance"],
                        edge.get("is_active", True),
                        edge.get("direction_type", "ONE_WAY"),
                        GRAPH_VERSION,
                    ),
                )
            conn.commit()


def seed_database():
    sync_graph_layout_to_db()
    with get_connection() as conn:
        with conn.cursor() as cur:
            cur.execute("SELECT COUNT(*) AS count FROM parking_slots")
            if cur.fetchone()["count"] == 0:
                for slot_id, slot_data in DEFAULT_MAP["nodes"].items():
                    cur.execute(
                        """
                        INSERT INTO parking_slots (
                            slot_id, occupied, reserved_by_vehicle_id, width_m, length_m,
                            slot_type, anchor_node, slot_group, updated_at
                        ) VALUES (%s, %s, NULL, %s, %s, %s, %s, %s, NOW())
                        """,
                        (
                            slot_id,
                            bool(slot_data["occupied"]),
                            slot_data["width"],
                            slot_data["length"],
                            slot_data["slot_type"],
                            slot_data["anchor_node"],
                            slot_data["group"],
                        ),
                    )
            cur.execute("SELECT COUNT(*) AS count FROM sensor_states")
            if cur.fetchone()["count"] == 0:
                for sensor in DEFAULT_SENSOR_STATE["node_sensors"].values():
                    cur.execute(
                        """
                        INSERT INTO sensor_states (
                            sensor_id, sensor_type, node_id, edge_id, status,
                            blocked_edges, observed_at, received_at, source, freshness
                        ) VALUES (%s, %s, %s, %s, %s, %s::jsonb, NULL, NULL, %s, %s)
                        """,
                        (
                            sensor["sensor_id"],
                            sensor["sensor_type"],
                            sensor["node_id"],
                            sensor["edge_id"],
                            sensor["status"],
                            json.dumps(sensor["blocked_edges"]),
                            sensor["source"],
                            sensor["freshness"],
                        ),
                    )
            cur.execute(
                """
                INSERT INTO system_config (config_key, config_value)
                VALUES (%s, %s::jsonb)
                ON CONFLICT (config_key) DO NOTHING
                """,
                (
                    "sensor_stale_timeout_seconds",
                    json.dumps({"value": SENSOR_STALE_TIMEOUT_SECONDS}),
                ),
            )
            conn.commit()


def reset_database():
    ensure_database()
    with get_connection() as conn:
        with conn.cursor() as cur:
            for table in (
                "vehicle_location_history",
                "vehicle_routes",
                "sensor_events",
                "vehicles",
            ):
                cur.execute(f"TRUNCATE TABLE {table} RESTART IDENTITY")
            cur.execute("TRUNCATE TABLE sensor_states")
            cur.execute("UPDATE parking_slots SET reserved_by_vehicle_id = NULL, updated_at = NOW()")
            for slot_id, slot_data in DEFAULT_MAP["nodes"].items():
                cur.execute(
                    """
                    UPDATE parking_slots
                    SET occupied = %s, reserved_by_vehicle_id = NULL, updated_at = NOW()
                    WHERE slot_id = %s
                    """,
                    (bool(slot_data["occupied"]), slot_id),
                )
            for sensor in DEFAULT_SENSOR_STATE["node_sensors"].values():
                cur.execute(
                    """
                    INSERT INTO sensor_states (
                        sensor_id, sensor_type, node_id, edge_id, status, blocked_edges,
                        observed_at, received_at, source, freshness
                    ) VALUES (%s, %s, %s, %s, %s, %s::jsonb, NULL, NULL, %s, %s)
                    ON CONFLICT (sensor_id) DO UPDATE SET
                        sensor_type = EXCLUDED.sensor_type,
                        node_id = EXCLUDED.node_id,
                        edge_id = EXCLUDED.edge_id,
                        status = EXCLUDED.status,
                        blocked_edges = EXCLUDED.blocked_edges,
                        observed_at = EXCLUDED.observed_at,
                        received_at = EXCLUDED.received_at,
                        source = EXCLUDED.source,
                        freshness = EXCLUDED.freshness
                    """,
                    (
                        sensor["sensor_id"],
                        sensor["sensor_type"],
                        sensor["node_id"],
                        sensor["edge_id"],
                        sensor["status"],
                        json.dumps(sensor["blocked_edges"]),
                        sensor["source"],
                        sensor["freshness"],
                    ),
                )
            conn.commit()
    save_system_input(copy.deepcopy(DEFAULT_INPUT))
    save_path_result(copy.deepcopy(DEFAULT_PATH_RESULT))
    save_vehicle_state(copy.deepcopy(DEFAULT_VEHICLE_STATE))
    sync_json_snapshots()


def sync_json_snapshots():
    _write_json(MAP_FILE, load_parking_map())
    _write_json(SENSOR_FILE, load_sensor_state())
    latest_vehicle = load_latest_vehicle_input()
    if latest_vehicle:
        _write_json(INPUT_FILE, latest_vehicle)
    _write_json(PATH_FILE, load_latest_path_result())
    latest_vehicle_state = load_vehicle_state()
    _write_json(VEHICLE_STATE_FILE, latest_vehicle_state)


def mark_stale_sensors():
    threshold = datetime.now(timezone.utc) - timedelta(
        seconds=SENSOR_STALE_TIMEOUT_SECONDS
    )
    with get_connection() as conn:
        with conn.cursor() as cur:
            cur.execute(
                """
                UPDATE sensor_states
                SET freshness = CASE
                    WHEN observed_at IS NULL THEN 'FRESH'
                    WHEN observed_at < %s THEN 'STALE'
                    ELSE 'FRESH'
                END
                """,
                (threshold,),
            )
            conn.commit()


def load_parking_map():
    ensure_database()
    with get_connection() as conn:
        with conn.cursor() as cur:
            cur.execute(
                """
                SELECT slot_id, occupied, reserved_by_vehicle_id, width_m, length_m,
                       slot_type, anchor_node, slot_group
                FROM parking_slots
                ORDER BY slot_id
                """
            )
            slots = cur.fetchall()
            cur.execute(
                """
                SELECT node_id, x, y
                FROM road_nodes
                ORDER BY node_id
                """
            )
            road_nodes = cur.fetchall()
            cur.execute(
                """
                SELECT edge_id, from_node, to_node, distance_m, is_active, direction_type
                FROM road_edges
                ORDER BY edge_id
                """
            )
            edges = cur.fetchall()

    data = {
        "metadata": {
            "name": "Smart Parking Layout",
            "updated_at": utc_now(),
            "graph_version": GRAPH_VERSION,
        },
        "nodes": {},
        "road_nodes": {},
        "edges": [],
    }
    for slot in slots:
        data["nodes"][slot["slot_id"]] = {
            "occupied": 1 if slot["occupied"] else 0,
            "reserved_by_vehicle_id": slot["reserved_by_vehicle_id"],
            "width": float(slot["width_m"]),
            "length": float(slot["length_m"]),
            "slot_type": slot["slot_type"],
            "anchor_node": slot["anchor_node"],
            "group": slot["slot_group"],
        }
    for node in road_nodes:
        data["road_nodes"][node["node_id"]] = {"coords": [node["x"], node["y"]]}
    for edge in edges:
        data["edges"].append(
            {
                "edge_id": edge["edge_id"],
                "from": edge["from_node"],
                "to": edge["to_node"],
                "distance": float(edge["distance_m"]),
                "is_active": edge["is_active"],
                "direction_type": edge["direction_type"],
            }
        )
    return data


def save_parking_map(data):
    ensure_database()
    with get_connection() as conn:
        with conn.cursor() as cur:
            for slot_id, slot_data in data["nodes"].items():
                cur.execute(
                    """
                    UPDATE parking_slots
                    SET occupied = %s,
                        reserved_by_vehicle_id = %s,
                        width_m = %s,
                        length_m = %s,
                        slot_type = %s,
                        anchor_node = %s,
                        slot_group = %s,
                        updated_at = NOW()
                    WHERE slot_id = %s
                    """,
                    (
                        bool(slot_data["occupied"]),
                        slot_data.get("reserved_by_vehicle_id"),
                        slot_data["width"],
                        slot_data["length"],
                        slot_data["slot_type"],
                        slot_data["anchor_node"],
                        slot_data["group"],
                        slot_id,
                    ),
                )
            conn.commit()
    _write_json(MAP_FILE, load_parking_map())


def load_system_input():
    latest = load_latest_vehicle_input()
    if latest:
        return latest
    return copy.deepcopy(DEFAULT_INPUT)


def save_system_input(data):
    snapshot = copy.deepcopy(data)
    snapshot["timestamp"] = utc_now()
    _write_json(INPUT_FILE, snapshot)


def load_path_result(vehicle_id=None):
    if vehicle_id:
        return get_vehicle_route_snapshot(vehicle_id)
    return load_latest_path_result()


def save_path_result(data):
    snapshot = copy.deepcopy(data)
    snapshot["last_updated"] = utc_now()
    _write_json(PATH_FILE, snapshot)


def load_sensor_state():
    ensure_database()
    mark_stale_sensors()
    with get_connection() as conn:
        with conn.cursor() as cur:
            cur.execute(
                """
                SELECT sensor_id, sensor_type, node_id, edge_id, status,
                       blocked_edges, observed_at, received_at, source, freshness
                FROM sensor_states
                ORDER BY sensor_id
                """
            )
            sensors = cur.fetchall()
    state = {"node_sensors": {}, "manual_blocked_edges": []}
    for sensor in sensors:
        key = sensor["node_id"] or sensor["sensor_id"]
        observed_at = sensor["observed_at"].isoformat() if sensor["observed_at"] else ""
        received_at = sensor["received_at"].isoformat() if sensor["received_at"] else ""
        state["node_sensors"][key] = {
            "sensor_id": sensor["sensor_id"],
            "sensor_type": sensor["sensor_type"],
            "node_id": sensor["node_id"],
            "edge_id": sensor["edge_id"],
            "status": sensor["status"],
            "blocked_edges": sensor["blocked_edges"],
            "observed_at": observed_at,
            "received_at": received_at,
            "last_seen_at": observed_at or received_at,
            "source": sensor["source"],
            "freshness": sensor["freshness"],
        }
    return state


def save_sensor_state(data):
    ensure_database()
    with get_connection() as conn:
        with conn.cursor() as cur:
            for sensor in data.get("node_sensors", {}).values():
                observed_at = parse_timestamp(sensor.get("observed_at"))
                received_at = parse_timestamp(sensor.get("received_at"))
                cur.execute(
                    """
                    INSERT INTO sensor_states (
                        sensor_id, sensor_type, node_id, edge_id, status,
                        blocked_edges, observed_at, received_at, source, freshness
                    ) VALUES (%s, %s, %s, %s, %s, %s::jsonb, %s, %s, %s, %s)
                    ON CONFLICT (sensor_id) DO UPDATE SET
                        sensor_type = EXCLUDED.sensor_type,
                        node_id = EXCLUDED.node_id,
                        edge_id = EXCLUDED.edge_id,
                        status = EXCLUDED.status,
                        blocked_edges = EXCLUDED.blocked_edges,
                        observed_at = EXCLUDED.observed_at,
                        received_at = EXCLUDED.received_at,
                        source = EXCLUDED.source,
                        freshness = EXCLUDED.freshness
                    """,
                    (
                        sensor["sensor_id"],
                        sensor["sensor_type"],
                        sensor.get("node_id"),
                        sensor.get("edge_id"),
                        sensor["status"],
                        json.dumps(sensor.get("blocked_edges", [])),
                        observed_at,
                        received_at,
                        sensor.get("source", "api"),
                        sensor.get("freshness", "FRESH"),
                    ),
                )
            conn.commit()
    _write_json(SENSOR_FILE, load_sensor_state())


def load_vehicle_state(vehicle_id=None):
    if vehicle_id:
        vehicle = get_vehicle(vehicle_id)
        if vehicle:
            return vehicle_to_state(vehicle)
    latest = list_active_vehicles(limit=1)
    if latest:
        return vehicle_to_state(latest[0])
    return copy.deepcopy(DEFAULT_VEHICLE_STATE)


def save_vehicle_state(data):
    snapshot = copy.deepcopy(data)
    snapshot["last_update_time"] = utc_now()
    _write_json(VEHICLE_STATE_FILE, snapshot)


def vehicle_to_state(vehicle):
    return {
        "vehicle_id": vehicle["vehicle_id"],
        "vehicle_type": vehicle["vehicle_type"],
        "selected_slot": vehicle["selected_slot"],
        "movement_status": vehicle["status"],
        "current_node": vehicle["current_node"],
        "current_edge": vehicle["current_edge"],
        "progress_on_edge": float(vehicle["progress_on_edge"]),
        "last_update_time": vehicle["updated_at"].isoformat(),
        "location_history": load_vehicle_history(vehicle["vehicle_id"]),
        "reroute_count": vehicle["reroute_count"],
        "message": vehicle["message"],
    }


def load_latest_vehicle_input():
    ensure_database()
    with get_connection() as conn:
        with conn.cursor() as cur:
            cur.execute(
                """
                SELECT vehicle_id, entry_node, length_m, width_m, vehicle_type, source,
                       created_at
                FROM vehicles
                ORDER BY created_at DESC
                LIMIT 1
                """
            )
            vehicle = cur.fetchone()
    if not vehicle:
        return None
    return {
        "vehicle_id": vehicle["vehicle_id"],
        "entry_node": vehicle["entry_node"],
        "length_m": float(vehicle["length_m"]),
        "width_m": float(vehicle["width_m"]),
        "vehicle_type": vehicle["vehicle_type"],
        "source": vehicle["source"],
        "timestamp": vehicle["created_at"].isoformat(),
    }


def load_latest_path_result():
    ensure_database()
    with get_connection() as conn:
        with conn.cursor() as cur:
            cur.execute(
                """
                SELECT vehicle_id
                FROM vehicle_routes
                ORDER BY created_at DESC
                LIMIT 1
                """
            )
            row = cur.fetchone()
    if not row:
        return copy.deepcopy(DEFAULT_PATH_RESULT)
    return get_vehicle_route_snapshot(row["vehicle_id"])


def create_vehicle_record(vehicle):
    ensure_database()
    payload = copy.deepcopy(vehicle)
    payload["timestamp"] = utc_now()
    with get_connection() as conn:
        with conn.cursor() as cur:
            cur.execute(
                """
                INSERT INTO vehicles (
                    vehicle_id, entry_node, length_m, width_m, vehicle_type, source,
                    status, selected_slot, current_node, current_edge, progress_on_edge,
                    reroute_count, message, created_at, updated_at
                ) VALUES (%s, %s, %s, %s, %s, %s, 'QUEUED', NULL, %s, NULL, 0, 0, %s, NOW(), NOW())
                ON CONFLICT (vehicle_id) DO UPDATE SET
                    entry_node = EXCLUDED.entry_node,
                    length_m = EXCLUDED.length_m,
                    width_m = EXCLUDED.width_m,
                    vehicle_type = EXCLUDED.vehicle_type,
                    source = EXCLUDED.source,
                    status = 'QUEUED',
                    selected_slot = NULL,
                    current_node = EXCLUDED.current_node,
                    current_edge = NULL,
                    progress_on_edge = 0,
                    reroute_count = 0,
                    message = EXCLUDED.message,
                    updated_at = NOW()
                """,
                (
                    payload["vehicle_id"],
                    payload["entry_node"],
                    payload["length_m"],
                    payload["width_m"],
                    payload["vehicle_type"],
                    payload["source"],
                    payload["entry_node"],
                    "Vehicle queued for processing.",
                ),
            )
            conn.commit()
    save_system_input(payload)
    sync_json_snapshots()
    return payload


def get_vehicle(vehicle_id):
    ensure_database()
    with get_connection() as conn:
        with conn.cursor() as cur:
            cur.execute("SELECT * FROM vehicles WHERE vehicle_id = %s", (vehicle_id,))
            return cur.fetchone()


def list_active_vehicles(limit=50, status_filter=None):
    ensure_database()
    query = "SELECT * FROM vehicles"
    params = []
    if status_filter:
        query += " WHERE status = %s"
        params.append(status_filter)
    query += " ORDER BY created_at DESC LIMIT %s"
    params.append(limit)
    with get_connection() as conn:
        with conn.cursor() as cur:
            cur.execute(query, params)
            return cur.fetchall()


def list_processable_vehicles(limit=50):
    ensure_database()
    with get_connection() as conn:
        with conn.cursor() as cur:
            cur.execute(
                """
                SELECT * FROM vehicles
                WHERE status IN ('QUEUED', 'PLANNING')
                ORDER BY created_at ASC
                LIMIT %s
                """,
                (limit,),
            )
            return cur.fetchall()


def update_vehicle_runtime(
    vehicle_id,
    *,
    status=UNSET,
    selected_slot=UNSET,
    current_node=UNSET,
    current_edge=UNSET,
    progress_on_edge=UNSET,
    reroute_count=UNSET,
    message=UNSET,
):
    ensure_database()
    updates = []
    params = []
    if status is not UNSET:
        updates.append("status = %s")
        params.append(status)
    if selected_slot is not UNSET:
        updates.append("selected_slot = %s")
        params.append(selected_slot)
    if current_node is not UNSET:
        updates.append("current_node = %s")
        params.append(current_node)
    if current_edge is not UNSET:
        updates.append("current_edge = %s")
        params.append(current_edge)
    if progress_on_edge is not UNSET:
        updates.append("progress_on_edge = %s")
        params.append(progress_on_edge)
    if reroute_count is not UNSET:
        updates.append("reroute_count = %s")
        params.append(reroute_count)
    if message is not UNSET:
        updates.append("message = %s")
        params.append(message)
    updates.append("updated_at = NOW()")
    params.append(vehicle_id)
    with get_connection() as conn:
        with conn.cursor() as cur:
            cur.execute(
                f"UPDATE vehicles SET {', '.join(updates)} WHERE vehicle_id = %s",
                params,
            )
            conn.commit()


def append_vehicle_history(
    vehicle_id,
    *,
    node_id=None,
    edge_id=None,
    progress=0,
    movement_status,
    reason=None,
):
    ensure_database()
    with get_connection() as conn:
        with conn.cursor() as cur:
            cur.execute(
                """
                INSERT INTO vehicle_location_history (
                    vehicle_id, node_id, edge_id, progress, movement_status, reason
                ) VALUES (%s, %s, %s, %s, %s, %s)
                """,
                (vehicle_id, node_id, edge_id, progress, movement_status, reason),
            )
            conn.commit()


def load_vehicle_history(vehicle_id):
    ensure_database()
    with get_connection() as conn:
        with conn.cursor() as cur:
            cur.execute(
                """
                SELECT node_id, edge_id, progress, movement_status, reason, created_at
                FROM vehicle_location_history
                WHERE vehicle_id = %s
                ORDER BY id ASC
                """,
                (vehicle_id,),
            )
            rows = cur.fetchall()
    return [
        {
            "node": row["node_id"],
            "edge": row["edge_id"],
            "progress": float(row["progress"]),
            "status": row["movement_status"],
            "reason": row["reason"],
            "created_at": row["created_at"].isoformat(),
        }
        for row in rows
    ]


def save_vehicle_route_snapshot(
    vehicle_id,
    *,
    route_kind,
    route_status,
    total_cost,
    route_nodes,
    route_edges,
    blocked_edges,
    slot_candidates,
    astar_score,
    selected_slot,
):
    ensure_database()
    with get_connection() as conn:
        with conn.cursor() as cur:
            cur.execute(
                """
                INSERT INTO vehicle_routes (
                    vehicle_id, route_kind, route_status, total_cost, route_nodes,
                    route_edges, blocked_edges, slot_candidates, astar_score,
                    selected_slot, graph_version
                ) VALUES (
                    %s, %s, %s, %s, %s::jsonb, %s::jsonb, %s::jsonb, %s::jsonb,
                    %s, %s, %s
                )
                """,
                (
                    vehicle_id,
                    route_kind,
                    route_status,
                    total_cost,
                    json.dumps(route_nodes),
                    json.dumps(route_edges),
                    json.dumps(blocked_edges),
                    json.dumps(slot_candidates),
                    astar_score,
                    selected_slot,
                    GRAPH_VERSION,
                ),
            )
            conn.commit()


def get_vehicle_route_snapshot(vehicle_id):
    ensure_database()
    vehicle = get_vehicle(vehicle_id)
    if not vehicle:
        return copy.deepcopy(DEFAULT_PATH_RESULT)
    with get_connection() as conn:
        with conn.cursor() as cur:
            cur.execute(
                """
                SELECT *
                FROM vehicle_routes
                WHERE vehicle_id = %s
                ORDER BY id DESC
                LIMIT 1
                """,
                (vehicle_id,),
            )
            route = cur.fetchone()
    history = load_vehicle_history(vehicle_id)
    current_location = {
        "node": vehicle["current_node"],
        "edge": vehicle["current_edge"],
        "progress": float(vehicle["progress_on_edge"]),
        "status": vehicle["status"],
    }
    if not route:
        return {
            **copy.deepcopy(DEFAULT_PATH_RESULT),
            "vehicle": {
                "vehicle_id": vehicle["vehicle_id"],
                "entry_node": vehicle["entry_node"],
                "length_m": float(vehicle["length_m"]),
                "width_m": float(vehicle["width_m"]),
                "vehicle_type": vehicle["vehicle_type"],
                "source": vehicle["source"],
                "timestamp": vehicle["created_at"].isoformat(),
            },
            "current_location": current_location,
            "location_history": history,
            "message": vehicle["message"],
        }
    return {
        "status": route["route_status"],
        "vehicle": {
            "vehicle_id": vehicle["vehicle_id"],
            "entry_node": vehicle["entry_node"],
            "length_m": float(vehicle["length_m"]),
            "width_m": float(vehicle["width_m"]),
            "vehicle_type": vehicle["vehicle_type"],
            "source": vehicle["source"],
            "timestamp": vehicle["created_at"].isoformat(),
        },
        "selected_slot": route["selected_slot"],
        "slot_candidates": route["slot_candidates"],
        "astar_score": float(route["astar_score"]) if route["astar_score"] is not None else None,
        "planned_route_nodes": route["route_nodes"] if route["route_kind"] in ("PLANNED", "ACTIVE") else [],
        "active_route_nodes": route["route_nodes"] if route["route_kind"] == "ACTIVE" else route["route_nodes"],
        "route_edges": route["route_edges"],
        "total_cost": float(route["total_cost"]),
        "reroute_count": vehicle["reroute_count"],
        "blocked_edges": route["blocked_edges"],
        "current_location": current_location,
        "location_history": history,
        "message": vehicle["message"],
        "last_updated": vehicle["updated_at"].isoformat(),
        "graph_version": route["graph_version"],
    }


def reserve_slot_for_vehicle(slot_id, vehicle_id):
    ensure_database()
    with get_connection() as conn:
        with conn.cursor() as cur:
            cur.execute(
                """
                UPDATE parking_slots
                SET reserved_by_vehicle_id = %s, updated_at = NOW()
                WHERE slot_id = %s
                  AND occupied = FALSE
                  AND (reserved_by_vehicle_id IS NULL OR reserved_by_vehicle_id = %s)
                RETURNING slot_id
                """,
                (vehicle_id, slot_id, vehicle_id),
            )
            reserved = cur.fetchone()
            conn.commit()
    return bool(reserved)


def mark_slot_occupied(slot_id, vehicle_id):
    ensure_database()
    with get_connection() as conn:
        with conn.cursor() as cur:
            cur.execute(
                """
                UPDATE parking_slots
                SET occupied = TRUE, reserved_by_vehicle_id = %s, updated_at = NOW()
                WHERE slot_id = %s
                """,
                (vehicle_id, slot_id),
            )
            conn.commit()


def release_slot(slot_id):
    ensure_database()
    with get_connection() as conn:
        with conn.cursor() as cur:
            cur.execute(
                """
                UPDATE parking_slots
                SET occupied = FALSE, reserved_by_vehicle_id = NULL, updated_at = NOW()
                WHERE slot_id = %s
                """,
                (slot_id,),
            )
            conn.commit()


def release_vehicle_reservations(vehicle_id):
    ensure_database()
    with get_connection() as conn:
        with conn.cursor() as cur:
            cur.execute(
                """
                UPDATE parking_slots
                SET reserved_by_vehicle_id = NULL, updated_at = NOW()
                WHERE reserved_by_vehicle_id = %s AND occupied = FALSE
                """,
                (vehicle_id,),
            )
            conn.commit()


def build_graph(map_data, blocked_edges=None):
    blocked = set(normalize_edge_id(edge_id) for edge_id in (blocked_edges or []))
    graph = {}
    for edge in map_data.get("edges", []):
        if not edge.get("is_active", True):
            continue
        edge_id = make_edge_id(edge["from"], edge["to"])
        if edge_id in blocked:
            continue
        graph.setdefault(edge["from"], {})[edge["to"]] = edge["distance"]
    return graph


def get_blocked_edges(sensor_state):
    blocked = set()
    for sensor in sensor_state.get("node_sensors", {}).values():
        if sensor.get("status") == "BLOCKED" and sensor.get("freshness", "FRESH") == "FRESH":
            for edge in sensor.get("blocked_edges", []):
                blocked.add(normalize_edge_id(edge))
    for edge in sensor_state.get("manual_blocked_edges", []):
        blocked.add(normalize_edge_id(edge))
    return sorted(blocked)


def edge_distance(map_data, from_node, to_node):
    for edge in map_data.get("edges", []):
        if edge["from"] == from_node and edge["to"] == to_node:
            return edge["distance"]
    return 0


def build_route_edges(route_nodes):
    return [
        {
            "from": route_nodes[index],
            "to": route_nodes[index + 1],
            "edge_id": make_edge_id(route_nodes[index], route_nodes[index + 1]),
        }
        for index in range(len(route_nodes) - 1)
    ]


def json_ready(value):
    if isinstance(value, Decimal):
        return float(value)
    if isinstance(value, datetime):
        return value.isoformat()
    if isinstance(value, dict):
        return {key: json_ready(item) for key, item in value.items()}
    if isinstance(value, list):
        return [json_ready(item) for item in value]
    if isinstance(value, tuple):
        return [json_ready(item) for item in value]
    return value


def ingest_sensor_event(payload):
    ensure_database()
    observed_at = parse_timestamp(payload.get("observed_at")) or parse_timestamp(
        payload.get("timestamp")
    )
    received_at = parse_timestamp(payload.get("received_at")) or datetime.now(timezone.utc)
    freshness = "FRESH"
    if observed_at and observed_at < datetime.now(timezone.utc) - timedelta(
        seconds=SENSOR_STALE_TIMEOUT_SECONDS
    ):
        freshness = "STALE"
    sensor_id = payload["sensor_id"]
    sensor_type = payload.get("sensor_type", "INTERSECTION_OBSTACLE")
    with get_connection() as conn:
        with conn.cursor() as cur:
            cur.execute(
                """
                INSERT INTO sensor_events (
                    sensor_id, sensor_type, node_id, edge_id, status, blocked_edges,
                    observed_at, received_at, source, sequence_no
                ) VALUES (
                    %s, %s, %s, %s, %s, %s::jsonb, %s, %s, %s, %s
                )
                """,
                (
                    sensor_id,
                    sensor_type,
                    payload.get("node_id"),
                    payload.get("edge_id"),
                    payload["status"],
                    json.dumps(payload.get("blocked_edges", [])),
                    observed_at,
                    received_at,
                    payload.get("source", "api"),
                    payload.get("sequence_no"),
                ),
            )
            cur.execute(
                """
                INSERT INTO sensor_states (
                    sensor_id, sensor_type, node_id, edge_id, status, blocked_edges,
                    observed_at, received_at, source, freshness
                ) VALUES (
                    %s, %s, %s, %s, %s, %s::jsonb, %s, %s, %s, %s
                )
                ON CONFLICT (sensor_id) DO UPDATE SET
                    sensor_type = EXCLUDED.sensor_type,
                    node_id = EXCLUDED.node_id,
                    edge_id = EXCLUDED.edge_id,
                    status = EXCLUDED.status,
                    blocked_edges = EXCLUDED.blocked_edges,
                    observed_at = EXCLUDED.observed_at,
                    received_at = EXCLUDED.received_at,
                    source = EXCLUDED.source,
                    freshness = EXCLUDED.freshness
                """,
                (
                    sensor_id,
                    sensor_type,
                    payload.get("node_id"),
                    payload.get("edge_id"),
                    payload["status"],
                    json.dumps(payload.get("blocked_edges", [])),
                    observed_at,
                    received_at,
                    payload.get("source", "api"),
                    freshness,
                ),
            )
            conn.commit()
    sync_json_snapshots()
    return load_sensor_state()


def list_stale_sensors():
    ensure_database()
    mark_stale_sensors()
    with get_connection() as conn:
        with conn.cursor() as cur:
            cur.execute(
                """
                SELECT sensor_id, sensor_type, node_id, edge_id, status,
                       blocked_edges, observed_at, received_at, source, freshness
                FROM sensor_states
                WHERE freshness = 'STALE'
                ORDER BY sensor_id
                """
            )
            rows = cur.fetchall()
    return rows


def build_system_state():
    active_vehicles = [
        {
            "vehicle_id": vehicle["vehicle_id"],
            "status": vehicle["status"],
            "selected_slot": vehicle["selected_slot"],
            "current_node": vehicle["current_node"],
            "current_edge": vehicle["current_edge"],
            "progress_on_edge": float(vehicle["progress_on_edge"]),
            "reroute_count": vehicle["reroute_count"],
            "message": vehicle["message"],
        }
        for vehicle in list_active_vehicles(limit=100)
        if vehicle["status"] not in ("ARRIVED", "FAILED", "CANCELLED")
    ]
    return {
        "parking_map": load_parking_map(),
        "latest_path_result": load_latest_path_result(),
        "latest_vehicle_state": load_vehicle_state(),
        "sensor_state": load_sensor_state(),
        "blocked_edges": get_blocked_edges(load_sensor_state()),
        "vehicles_active": active_vehicles,
        "generated_at": utc_now(),
        "graph_version": GRAPH_VERSION,
    }


def get_graph_audit_report():
    map_data = load_parking_map()
    edge_pairs = {
        (edge["from"], edge["to"]): edge
        for edge in map_data["edges"]
    }
    corridors = []

    for corridor in GRAPH_AUDIT_SPEC:
        start_node, end_node = corridor["nodes"]
        forward = edge_pairs.get((start_node, end_node))
        reverse = edge_pairs.get((end_node, start_node))
        if corridor["direction_mode"] == "TWO_WAY":
            status = "PASS" if forward and reverse else "FAIL"
        else:
            status = "PASS" if forward and not reverse else "FAIL"

        corridors.append(
            {
                "corridor_id": corridor["corridor_id"],
                "from_node": start_node,
                "to_node": end_node,
                "direction_mode": corridor["direction_mode"],
                "distance_m": corridor["distance_m"],
                "forward_edge": forward["edge_id"] if forward else None,
                "reverse_edge": reverse["edge_id"] if reverse else None,
                "status": status,
                "reason": corridor["reason"],
            }
        )

    return {
        "graph_version": GRAPH_VERSION,
        "corridors": corridors,
    }


def get_reachability_report():
    from module_3_dijkstra import dijkstra

    map_data = load_parking_map()
    report = []
    for slot_id in sorted(map_data["nodes"]):
        cost, route_nodes = dijkstra("Entrance", slot_id, map_data, blocked_edges=[])
        report.append(
            {
                "slot_id": slot_id,
                "reachable": bool(route_nodes),
                "cost": cost,
                "route_nodes": route_nodes,
            }
        )
    return {
        "graph_version": GRAPH_VERSION,
        "slots": report,
    }


def validate_graph():
    map_data = load_parking_map()
    node_ids = set(map_data["road_nodes"])
    errors = []
    seen_edges = set()
    for edge in map_data["edges"]:
        if edge["from"] not in node_ids:
            errors.append(f"Missing from_node {edge['from']} for edge {edge['edge_id']}")
        if edge["to"] not in node_ids:
            errors.append(f"Missing to_node {edge['to']} for edge {edge['edge_id']}")
        if edge["edge_id"] in seen_edges:
            errors.append(f"Duplicate edge_id {edge['edge_id']}")
        seen_edges.add(edge["edge_id"])
    for slot_id, slot in map_data["nodes"].items():
        if slot["anchor_node"] not in node_ids:
            errors.append(f"Slot {slot_id} has invalid anchor_node {slot['anchor_node']}")

    audit_report = get_graph_audit_report()
    for corridor in audit_report["corridors"]:
        if corridor["status"] != "PASS":
            errors.append(
                f"Corridor {corridor['corridor_id']} direction mismatch for "
                f"{corridor['from_node']} <-> {corridor['to_node']}"
            )

    reachability_report = get_reachability_report()
    for slot in reachability_report["slots"]:
        if not slot["reachable"]:
            errors.append(f"Slot {slot['slot_id']} is not reachable from Entrance")
    return errors
