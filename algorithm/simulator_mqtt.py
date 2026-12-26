"""Publish deterministic demo telemetry to EMQX for local end-to-end checks."""
import json
import os
import uuid
from datetime import UTC, datetime

import paho.mqtt.publish as publish

host = os.getenv("MQTT_HOST", "127.0.0.1")
site = os.getenv("SMART_PARKING_SITE", "demo")
sensor = os.getenv("SENSOR_CODE", "OBS-L1-J1")
payload = {"event_id": str(uuid.uuid4()), "sensor_code": sensor, "status": os.getenv("SENSOR_STATUS", "BLOCKED"), "blocked_edge_codes": ["J1-RAMP"], "observed_at": datetime.now(UTC).isoformat()}
publish.single(f"smart-parking/{site}/sensors/{sensor}/telemetry", json.dumps(payload), hostname=host)
print(json.dumps(payload))
