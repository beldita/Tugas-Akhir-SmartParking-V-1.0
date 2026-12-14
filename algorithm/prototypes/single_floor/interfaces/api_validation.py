import math

from engine.parking_state import (
    get_vehicle,
    load_parking_map,
    make_edge_id,
    parse_timestamp,
    slot_type_for_dimensions,
)


VALID_SENSOR_STATUSES = {"CLEAR", "BLOCKED", "STALE", "OFFLINE"}


def build_error(error_code, message, details=None):
    return {
        "error_code": error_code,
        "message": message,
        "details": details or {},
    }


def validate_vehicle_payload(payload):
    if not isinstance(payload, dict):
        return build_error(
            "INVALID_VEHICLE_PAYLOAD",
            "Payload kendaraan harus berupa object JSON.",
        )

    details = {}
    required_fields = ("vehicle_id", "entry_node", "length_m", "width_m")
    for field in required_fields:
        if field not in payload:
            details[field] = "Field wajib."

    if details:
        return build_error("INVALID_VEHICLE_PAYLOAD", "Payload kendaraan tidak lengkap.", details)

    map_data = load_parking_map()
    valid_nodes = set(map_data["road_nodes"])

    if not isinstance(payload["vehicle_id"], str) or not payload["vehicle_id"].strip():
        details["vehicle_id"] = "vehicle_id harus berupa teks dan tidak boleh kosong."

    if not isinstance(payload["entry_node"], str) or payload["entry_node"] not in valid_nodes:
        details["entry_node"] = "Node masuk tidak valid."

    try:
        length_m = float(payload["length_m"])
        if not math.isfinite(length_m) or length_m < 1.0 or length_m > 20.0:
            details["length_m"] = "Panjang kendaraan di luar rentang wajar."
    except (TypeError, ValueError):
        details["length_m"] = "Panjang kendaraan harus numerik."
        length_m = None

    try:
        width_m = float(payload["width_m"])
        if not math.isfinite(width_m) or width_m < 0.5 or width_m > 5.0:
            details["width_m"] = "Lebar kendaraan di luar rentang wajar."
    except (TypeError, ValueError):
        details["width_m"] = "Lebar kendaraan harus numerik."
        width_m = None

    if length_m is not None and width_m is not None and payload.get("vehicle_type"):
        derived = slot_type_for_dimensions(length_m, width_m)
        if payload["vehicle_type"] != derived:
            details["vehicle_type"] = (
                f"Tipe kendaraan tidak konsisten dengan dimensi. Expected {derived}."
            )

    existing = get_vehicle(payload["vehicle_id"])
    if existing and existing["status"] not in ("ARRIVED", "FAILED", "CANCELLED"):
        details["vehicle_id"] = "vehicle_id sedang aktif dan tidak boleh diduplikasi."

    if details:
        return build_error("INVALID_VEHICLE_PAYLOAD", "Payload kendaraan tidak valid.", details)
    return None


def validate_sensor_payload(payload):
    details = {}
    if "sensor_id" not in payload:
        details["sensor_id"] = "Field wajib."
    has_node = bool(payload.get("node_id"))
    has_edge = bool(payload.get("edge_id"))
    if not has_node and not has_edge:
        details["location"] = "Harus ada node_id atau edge_id."

    if payload.get("status") not in VALID_SENSOR_STATUSES:
        details["status"] = "Status sensor tidak valid."

    if payload.get("observed_at"):
        try:
            parse_timestamp(payload["observed_at"])
        except Exception:
            details["observed_at"] = "Timestamp observed_at tidak valid."

    map_data = load_parking_map()
    valid_nodes = set(map_data["road_nodes"])
    valid_edges = {edge["edge_id"] for edge in map_data["edges"]}

    if has_node and payload["node_id"] not in valid_nodes:
        details["node_id"] = "node_id tidak valid."
    if has_edge and payload["edge_id"] not in valid_edges:
        details["edge_id"] = "edge_id tidak valid."
    for blocked_edge in payload.get("blocked_edges", []):
        if blocked_edge not in valid_edges:
            details.setdefault("blocked_edges", []).append(
                f"Blocked edge {blocked_edge} tidak valid."
            )

    if details:
        return build_error("INVALID_SENSOR_PAYLOAD", "Payload sensor tidak valid.", details)
    return None


def validate_vehicle_query_params(limit_value, status_filter=None):
    details = {}
    try:
        limit = int(limit_value)
        if limit < 1 or limit > 500:
            details["limit"] = "limit harus di antara 1 sampai 500."
    except (TypeError, ValueError):
        details["limit"] = "limit harus integer."
        limit = None

    valid_statuses = {
        "QUEUED",
        "PLANNING",
        "MOVING",
        "WAITING",
        "REROUTING",
        "ARRIVED",
        "FAILED",
        "CANCELLED",
    }
    if status_filter and status_filter not in valid_statuses:
        details["status"] = "status filter tidak valid."

    if details:
        return None, build_error("INVALID_QUERY", "Query parameter tidak valid.", details)
    return limit, None
