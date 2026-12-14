import json
import logging
import os
import time
from urllib.error import HTTPError, URLError
from urllib.request import Request, urlopen

import paho.mqtt.client as mqtt


FALLBACK_HOST = os.environ.get("PARKING_MQTT_HOST", "emqx")
FALLBACK_PORT = int(os.environ.get("PARKING_MQTT_PORT", "1883"))
FALLBACK_SITE = os.environ.get("PARKING_MQTT_SITE", "demo")
FALLBACK_PREFIX = os.environ.get("PARKING_MQTT_TOPIC_PREFIX", "smart-parking")
CONFIG_URL = os.environ.get("PARKING_MQTT_CONFIG_URL", "http://nginx/api/system/mqtt-config")
TELEMETRY_URL = os.environ.get("PARKING_TELEMETRY_URL", "http://nginx/api/telemetry/sensors")
TOKEN = os.environ.get("PARKING_TELEMETRY_TOKEN", "")
POLL_INTERVAL_S = int(os.environ.get("PARKING_MQTT_CONFIG_POLL_S", "10"))

log = logging.getLogger(__name__)


def fetch_dynamic_config() -> dict:
    fallback = {
        "mqtt_host": FALLBACK_HOST,
        "mqtt_port": FALLBACK_PORT,
        "mqtt_site": FALLBACK_SITE,
        "mqtt_topic_prefix": FALLBACK_PREFIX,
        "topic": f"{FALLBACK_PREFIX}/{FALLBACK_SITE}/sensors/+/telemetry",
    }
    headers = {"Accept": "application/json"}
    if TOKEN:
        headers["X-Parking-Telemetry-Token"] = TOKEN
    req = Request(CONFIG_URL, headers=headers, method="GET")
    try:
        with urlopen(req, timeout=4) as response:
            data = json.loads(response.read().decode())
            if isinstance(data, dict) and data.get("topic") and data.get("mqtt_host"):
                return {
                    "mqtt_host": str(data["mqtt_host"]),
                    "mqtt_port": int(data.get("mqtt_port", FALLBACK_PORT)),
                    "mqtt_site": str(data.get("mqtt_site", FALLBACK_SITE)),
                    "mqtt_topic_prefix": str(data.get("mqtt_topic_prefix", FALLBACK_PREFIX)),
                    "topic": str(data["topic"]),
                }
    except (HTTPError, URLError, ValueError, OSError) as exc:
        log.warning("Could not fetch dynamic MQTT config (%s), using last known/fallback.", exc)
    return fallback


def make_client(active_topic: str) -> mqtt.Client:
    def on_connect(client, _userdata, _flags, reason, _properties):
        if reason.is_failure:
            log.error("Broker rejected connection: %s", reason)
            return
        result, _ = client.subscribe(active_topic, qos=1)
        if result != mqtt.MQTT_ERR_SUCCESS:
            log.error("Could not subscribe to %s: %s", active_topic, result)
            return
        log.info("Subscribed dynamically to %s", active_topic)

    def on_message(client, _userdata, message):
        try:
            payload = json.loads(message.payload)
            if not isinstance(payload, dict):
                raise ValueError("expected JSON object")
            parts = message.topic.split("/")
            # Expected: {prefix...}/{site}/sensors/{sensor_code}/telemetry
            sensor_code = parts[-2] if len(parts) >= 2 and parts[-1] == "telemetry" else parts[3]
            payload["sensor_code"] = sensor_code
        except (UnicodeDecodeError, ValueError, IndexError):
            log.warning("Discarding invalid telemetry on %s", message.topic)
            client.ack(message.mid, message.qos)
            return

        headers = {"Content-Type": "application/json", "Accept": "application/json"}
        if TOKEN:
            headers["X-Parking-Telemetry-Token"] = TOKEN
        request = Request(TELEMETRY_URL, json.dumps(payload).encode(), headers, method="POST")
        try:
            with urlopen(request, timeout=5) as response:
                log.info("Delivered telemetry from %s (%s)", message.topic, response.status)
        except HTTPError as error:
            if error.code not in (400, 422):
                log.error("Laravel HTTP error %s for %s", error.code, message.topic)
                return
            log.warning("Laravel rejected telemetry from %s (%s)", message.topic, error.code)

        client.ack(message.mid, message.qos)

    client = mqtt.Client(
        mqtt.CallbackAPIVersion.VERSION2,
        client_id="smart-parking-dynamic-subscriber",
        clean_session=False,
        manual_ack=True,
    )
    client.on_connect = on_connect
    client.on_message = on_message
    return client


def run_forever() -> None:
    logging.basicConfig(level=logging.INFO)
    cfg = fetch_dynamic_config()
    active_host = cfg["mqtt_host"]
    active_port = cfg["mqtt_port"]
    active_topic = cfg["topic"]

    log.info("Starting dynamic MQTT subscriber on %s:%s topic=%s", active_host, active_port, active_topic)
    client = make_client(active_topic)
    client.connect(active_host, active_port, keepalive=30)
    client.loop_start()

    try:
        while True:
            time.sleep(POLL_INTERVAL_S)
            latest = fetch_dynamic_config()
            new_host = latest["mqtt_host"]
            new_port = latest["mqtt_port"]
            new_topic = latest["topic"]

            if new_host != active_host or new_port != active_port:
                log.info("Broker changed (%s:%s -> %s:%s). Reconnecting live...", active_host, active_port, new_host, new_port)
                try:
                    client.loop_stop()
                    client.disconnect()
                except Exception:
                    pass
                active_host, active_port, active_topic = new_host, new_port, new_topic
                client = make_client(active_topic)
                client.connect(active_host, active_port, keepalive=30)
                client.loop_start()
            elif new_topic != active_topic:
                log.info("Topic changed (%s -> %s). Resubscribing live...", active_topic, new_topic)
                client.unsubscribe(active_topic)
                result, _ = client.subscribe(new_topic, qos=1)
                if result == mqtt.MQTT_ERR_SUCCESS:
                    active_topic = new_topic
                    log.info("Successfully switched subscription to %s", active_topic)
    except KeyboardInterrupt:
        log.info("Shutting down MQTT subscriber.")
    finally:
        client.loop_stop()
        client.disconnect()


if __name__ == "__main__":
    run_forever()
