import json
from http import HTTPStatus
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from urllib.parse import parse_qs, urlparse

from engine import workflow
from engine import vehicle_input
from interfaces.api_validation import (
    build_error,
    validate_sensor_payload,
    validate_vehicle_payload,
    validate_vehicle_query_params,
)
from engine.parking_state import (
    build_system_state,
    get_vehicle_route_snapshot,
    ingest_sensor_event,
    list_active_vehicles,
    list_stale_sensors,
    load_parking_map,
    load_sensor_state,
    load_system_input,
    load_vehicle_state,
    sync_json_snapshots,
    utc_now,
)


HOST = "0.0.0.0"
PORT = 8080


class SmartParkingHandler(BaseHTTPRequestHandler):
    server_version = "SmartParkingAPI/2.0"

    def _read_json_body(self):
        content_length = int(self.headers.get("Content-Length", "0"))
        if content_length == 0:
            return {}
        raw_body = self.rfile.read(content_length)
        return json.loads(raw_body.decode("utf-8"))

    def _send_json(self, payload, status=HTTPStatus.OK):
        body = json.dumps(payload, indent=4).encode("utf-8")
        self.send_response(status)
        self.send_header("Content-Type", "application/json")
        self.send_header("Content-Length", str(len(body)))
        self.end_headers()
        self.wfile.write(body)

    def _send_error(self, error_payload, status=HTTPStatus.BAD_REQUEST):
        payload = {
            **error_payload,
            "timestamp": utc_now(),
        }
        self._send_json(payload, status=status)

    def do_GET(self):
        parsed = urlparse(self.path)
        query = parse_qs(parsed.query)

        if parsed.path == "/api/health":
            self._send_json(
                {
                    "status": "OK",
                    "service": "SmartParkingAPI",
                    "generated_at": utc_now(),
                }
            )
            return

        if parsed.path == "/api/parking/slots":
            self._send_json(load_parking_map())
            return

        if parsed.path == "/api/vehicles/active":
            limit_value = query.get("limit", ["50"])[0]
            status_filter = query.get("status", [None])[0]
            limit, error = validate_vehicle_query_params(limit_value, status_filter)
            if error:
                self._send_error(error)
                return
            vehicles = [
                {
                    "vehicle_id": vehicle["vehicle_id"],
                    "entry_node": vehicle["entry_node"],
                    "vehicle_type": vehicle["vehicle_type"],
                    "status": vehicle["status"],
                    "selected_slot": vehicle["selected_slot"],
                    "current_node": vehicle["current_node"],
                    "current_edge": vehicle["current_edge"],
                    "progress_on_edge": float(vehicle["progress_on_edge"]),
                    "reroute_count": vehicle["reroute_count"],
                    "message": vehicle["message"],
                    "updated_at": vehicle["updated_at"].isoformat(),
                }
                for vehicle in list_active_vehicles(limit=limit, status_filter=status_filter)
            ]
            self._send_json(
                {
                    "items": vehicles,
                    "count": len(vehicles),
                    "generated_at": utc_now(),
                }
            )
            return

        if parsed.path == "/api/system/graph":
            parking_map = load_parking_map()
            sensor_state = load_sensor_state()
            self._send_json(
                {
                    "graph_version": parking_map["metadata"]["graph_version"],
                    "road_nodes": parking_map["road_nodes"],
                    "edges": parking_map["edges"],
                    "blocked_edges": sorted(
                        {
                            edge
                            for sensor in sensor_state["node_sensors"].values()
                            if sensor["status"] == "BLOCKED"
                            and sensor.get("freshness", "FRESH") == "FRESH"
                            for edge in sensor.get("blocked_edges", [])
                        }
                    ),
                }
            )
            return

        if parsed.path == "/api/system/state":
            self._send_json(build_system_state())
            return

        if parsed.path == "/api/sensors/state":
            sensor_state = load_sensor_state()
            self._send_json(
                {
                    "sensor_state": sensor_state,
                    "generated_at": utc_now(),
                }
            )
            return

        if parsed.path == "/api/sensors/stale":
            stale_rows = list_stale_sensors()
            self._send_json(
                {
                    "items": [
                        {
                            "sensor_id": row["sensor_id"],
                            "sensor_type": row["sensor_type"],
                            "node_id": row["node_id"],
                            "edge_id": row["edge_id"],
                            "status": row["status"],
                            "blocked_edges": row["blocked_edges"],
                            "observed_at": row["observed_at"].isoformat()
                            if row["observed_at"]
                            else None,
                            "received_at": row["received_at"].isoformat()
                            if row["received_at"]
                            else None,
                            "source": row["source"],
                            "freshness": row["freshness"],
                        }
                        for row in stale_rows
                    ],
                    "count": len(stale_rows),
                    "generated_at": utc_now(),
                }
            )
            return

        if parsed.path.startswith("/api/routes/"):
            vehicle_id = parsed.path.rsplit("/", 1)[-1]
            snapshot = get_vehicle_route_snapshot(vehicle_id)
            if not snapshot.get("vehicle") or snapshot["vehicle"]["vehicle_id"] != vehicle_id:
                self._send_error(
                    build_error(
                        "ROUTE_NOT_FOUND",
                        f"Route untuk kendaraan {vehicle_id} tidak ditemukan.",
                    ),
                    status=HTTPStatus.NOT_FOUND,
                )
                return
            self._send_json(snapshot)
            return

        self._send_error(
            build_error("NOT_FOUND", "Endpoint tidak ditemukan."),
            status=HTTPStatus.NOT_FOUND,
        )

    def do_POST(self):
        parsed = urlparse(self.path)
        try:
            payload = self._read_json_body()
        except json.JSONDecodeError:
            self._send_error(
                build_error("INVALID_JSON", "Body JSON tidak valid."),
                status=HTTPStatus.BAD_REQUEST,
            )
            return

        if parsed.path == "/api/vehicles/ingest":
            error = validate_vehicle_payload(payload)
            if error:
                self._send_error(error)
                return
            if payload.get("run_engine", True):
                result = workflow.run_simulation(mode="MANUAL", vehicle_payload=payload)
            else:
                vehicle = vehicle_input.update_parking_system(
                    mode="MANUAL",
                    vehicle_payload=payload,
                )
                result = {"status": "QUEUED", "vehicle": vehicle, "queued_at": utc_now()}
            sync_json_snapshots()
            self._send_json(result, status=HTTPStatus.CREATED)
            return

        if parsed.path == "/api/sensors/events":
            error = validate_sensor_payload(payload)
            if error:
                self._send_error(error)
                return
            sensor_state = ingest_sensor_event(payload)
            self._send_json(
                {
                    "status": "UPDATED",
                    "sensor_state": sensor_state,
                    "generated_at": utc_now(),
                },
                status=HTTPStatus.CREATED,
            )
            return

        if parsed.path == "/api/simulation/run":
            vehicle_payload = payload.get("vehicle")
            if vehicle_payload:
                error = validate_vehicle_payload(vehicle_payload)
                if error:
                    self._send_error(error)
                    return
            result = workflow.run_simulation(
                mode=payload.get("mode", "AUTO"),
                vehicle_payload=vehicle_payload,
            )
            self._send_json(result, status=HTTPStatus.CREATED)
            return

        if parsed.path == "/api/queue/process":
            limit, error = validate_vehicle_query_params(payload.get("limit", 50))
            if error:
                self._send_error(error)
                return
            results = workflow.process_active_queue(limit=limit)
            self._send_json(
                {
                    "status": "PROCESSED",
                    "count": len(results),
                    "items": results,
                },
                status=HTTPStatus.CREATED,
            )
            return

        self._send_error(
            build_error("NOT_FOUND", "Endpoint tidak ditemukan."),
            status=HTTPStatus.NOT_FOUND,
        )


def run_api_server(host=HOST, port=PORT):
    server = ThreadingHTTPServer((host, port), SmartParkingHandler)
    print(f"Smart Parking API berjalan di http://{host}:{port}")
    server.serve_forever()


if __name__ == "__main__":
    run_api_server()
