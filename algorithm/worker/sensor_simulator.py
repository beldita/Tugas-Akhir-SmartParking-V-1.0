#!/usr/bin/env python3
"""Interactive and CLI MQTT sensor simulator for Smart Parking IoT (2-Floor Garage).

Aligned with the active two-floor garage layout:
    backend/laravel/database/seeders/RealTwoFloorGarageSeeder.php
    (version = real-two-floor-garage-v1)

Sensors (32 total):
    - Gate length (1):         US-ENTRY                 (MEASURED / length_m)
    - Ceiling ultrasonic (15): US-N1..US-N7 (L1),
                               US-N8..US-N14 (L2),
                               US-RAMP-L1-L2            (PASSING / CLEAR / BLOCKED or detected: bool)
    - Slot LDR (16):           LDR-A..LDR-H (L1),
                               LDR-I..LDR-P (L2)        (AVAILABLE / OCCUPIED or occupied: bool)

Publishes QoS 1 JSON telemetry to EMQX on:
    smart-parking/{site}/sensors/{sensor_code}/telemetry

Examples:
    python3 algorithm/worker/sensor_simulator.py
    python3 algorithm/worker/sensor_simulator.py --list-scenarios
    python3 algorithm/worker/sensor_simulator.py --scenario far-slot
    python3 algorithm/worker/sensor_simulator.py --scenario l2-obstacle
    python3 algorithm/worker/sensor_simulator.py --scenario ramp-blocked
    python3 algorithm/worker/sensor_simulator.py --scenario rush-hour
    python3 algorithm/worker/sensor_simulator.py --scenario bool-esp32
    python3 algorithm/worker/sensor_simulator.py --scenario congestion-recover
    python3 algorithm/worker/sensor_simulator.py --reset
"""

from __future__ import annotations

import argparse
import datetime as dt
import json
import os
import shutil
import subprocess
import sys
import time
import uuid
from typing import Any


DEFAULT_HOST = os.environ.get("PARKING_MQTT_HOST", "127.0.0.1")
DEFAULT_PORT = int(os.environ.get("PARKING_MQTT_PORT", "1884"))
DEFAULT_SITE = os.environ.get("PARKING_MQTT_SITE", "demo")

GATE_SENSOR = "US-ENTRY"
L1_SLOTS = ["A", "B", "C", "D", "E", "F", "G", "H"]
L2_SLOTS = ["I", "J", "K", "L", "M", "N", "O", "P"]
SLOT_CODES = L1_SLOTS + L2_SLOTS
CEILING_SENSORS = [
    "US-N1", "US-N2", "US-N3", "US-N4", "US-N5", "US-N6", "US-N7",
    "US-N8", "US-N9", "US-N10", "US-N11", "US-N12", "US-N13", "US-N14",
    "US-RAMP-L1-L2",
]
DEFAULT_OCCUPIED = {"C", "D", "F", "J", "N"}


def build_payload(status: str | None = None, length_m: float | None = None, extra: dict[str, Any] | None = None, source: str = "simulator") -> dict[str, Any]:
    payload: dict[str, Any] = {
        "event_id": str(uuid.uuid4()),
        "source": source,
        "observed_at": dt.datetime.now(dt.timezone.utc).isoformat(),
    }
    if status is not None:
        payload["status"] = status.upper()
    if extra:
        payload.update(extra)
    if length_m is not None:
        if length_m <= 0:
            raise ValueError("length_m harus bernilai positif.")
        payload["length_m"] = round(float(length_m), 2)
    return payload


def topic_for(site: str, sensor_code: str) -> str:
    return f"smart-parking/{site}/sensors/{sensor_code}/telemetry"


def publish_via_paho(host: str, port: int, topic: str, message: str) -> None:
    import paho.mqtt.client as mqtt

    client = mqtt.Client(mqtt.CallbackAPIVersion.VERSION2)
    client.connect(host, port, keepalive=30)
    client.loop_start()
    try:
        info = client.publish(topic, payload=message, qos=1)
        info.wait_for_publish(timeout=5)
        if not info.is_published():
            raise RuntimeError("Pesan MQTT tidak terkirim dalam batas waktu 5 detik.")
    finally:
        client.loop_stop()
        client.disconnect()


def publish_via_mosquitto(host: str, port: int, topic: str, message: str) -> None:
    subprocess.run(
        ["mosquitto_pub", "-h", host, "-p", str(port), "-q", "1", "-t", topic, "-m", message],
        check=True,
        timeout=5,
    )


def publish(
    host: str,
    port: int,
    site: str,
    sensor_code: str,
    status: str | None = None,
    length_m: float | None = None,
    extra: dict[str, Any] | None = None,
    source: str = "simulator",
) -> None:
    payload = build_payload(status=status, length_m=length_m, extra=extra, source=source)
    topic = topic_for(site, sensor_code)
    message = json.dumps(payload)

    try:
        publish_via_paho(host, port, topic, message)
        transport = "paho-mqtt"
    except ImportError:
        if shutil.which("mosquitto_pub"):
            publish_via_mosquitto(host, port, topic, message)
            transport = "mosquitto_pub"
        else:
            raise SystemExit(
                "Tidak ditemukan 'paho-mqtt' maupun 'mosquitto_pub'.\n"
                "Pasang salah satu: `pip install paho-mqtt` atau `sudo apt install mosquitto-clients`."
            )

    print(f"[SENT via {transport}] {topic}")
    print(f"  {message}")


def reset_garage_defaults(host: str, port: int, site: str) -> None:
    """Restore default 2-floor garage occupancy and clear all lane obstructions."""
    for sensor in CEILING_SENSORS:
        publish(host, port, site, sensor, "CLEAR")
    for slot in SLOT_CODES:
        status = "OCCUPIED" if slot in DEFAULT_OCCUPIED else "AVAILABLE"
        publish(host, port, site, f"LDR-{slot}", status)


def scenario_steps(name: str) -> list[tuple[str, str | None, float | None, dict[str, Any] | None, str]]:
    """Return list of (sensor_code, status, length_m, extra_json, description)."""
    if name == "far-slot":
        return [
            *[(f"LDR-{s}", "OCCUPIED", None, None, f"Tutup slot L1 ({s}) agar kendaraan dipaksa ke Lantai 2") for s in L1_SLOTS],
            ("LDR-I", "AVAILABLE", None, None, "Pastikan slot jauh L2-I tersedia"),
            ("LDR-P", "AVAILABLE", None, None, "Pastikan slot jauh L2-P tersedia"),
            ("US-RAMP-L1-L2", "CLEAR", None, None, "Pastikan Ramp L1->L2 terbuka"),
            (GATE_SENSOR, "MEASURED", 11.2, None, "Mobil BESAR 11.2m masuk ENTRY -> diarahkan ke Lantai 2"),
            ("US-N1", "PASSING", None, None, "Tracking live: melewati N1"),
            ("US-RAMP-L1-L2", "PASSING", None, None, "Tracking live: naik Ramp L1->L2"),
            ("US-N8", "PASSING", None, None, "Tracking live: tiba di N8 Lantai 2"),
        ]

    if name == "l2-obstacle":
        return [
            *[(f"LDR-{s}", "OCCUPIED", None, None, f"Isi slot L1 ({s}) -> arahkan ke Lantai 2") for s in L1_SLOTS],
            ("LDR-I", "AVAILABLE", None, None, "Pastikan slot L2-I kosong"),
            ("LDR-P", "AVAILABLE", None, None, "Pastikan slot LARGE L2-P kosong"),
            ("US-RAMP-L1-L2", "CLEAR", None, None, "Buka Ramp L1->L2"),
            (GATE_SENSOR, "MEASURED", 11.2, None, "Mobil BESAR 11.2m masuk -> rute ke Lantai 2"),
            ("US-N8", "PASSING", None, None, "Tracking live: mobil sudah di Lantai 2 (N8)"),
            ("US-N9", "BLOCKED", None, None, "Rintangan di lorong N9 Lantai 2 -> picu reroute!"),
            ("US-N10", "BLOCKED", None, None, "Rintangan di lorong N10 Lantai 2 -> uji isolasi rute!"),
            ("US-N10", "CLEAR", None, None, "Buka kembali lorong N10"),
            ("US-N9", "CLEAR", None, None, "Buka kembali lorong N9"),
        ]

    if name == "ramp-blocked":
        return [
            *[(f"LDR-{s}", "OCCUPIED", None, None, f"Penuhi seluruh slot L1 ({s})") for s in L1_SLOTS],
            ("US-RAMP-L1-L2", "BLOCKED", None, None, "Blokir satu-satunya Ramp L1->L2 -> harus NO_ROUTE"),
            (GATE_SENSOR, "MEASURED", 11.2, None, "Uji mobil LARGE 11.2m saat Ramp tertutup (NO_ROUTE)"),
            ("US-RAMP-L1-L2", "CLEAR", None, None, "Buka kembali Ramp L1->L2 -> uji auto-recovery!"),
        ]

    if name == "rush-hour":
        return [
            ("US-N1", "CLEAR", None, None, "Pastikan gerbang & lorong utama lancar"),
            ("US-N2", "CLEAR", None, None, "Pastikan koridor N2 lancar"),
            ("US-N3", "CLEAR", None, None, "Pastikan koridor N3 lancar"),
            (GATE_SENSOR, "MEASURED", 4.3, None, "Mobil #1 (SMALL 4.3m) masuk"),
            ("LDR-E", "OCCUPIED", None, None, "Mobil #1 menempati slot E"),
            (GATE_SENSOR, "MEASURED", 11.4, None, "Mobil #2 (LARGE 11.4m) masuk bergantian"),
            ("LDR-H", "OCCUPIED", None, None, "Mobil #2 menempati slot H"),
            (GATE_SENSOR, "MEASURED", 4.6, None, "Mobil #3 (SMALL 4.6m) masuk bergantian"),
            ("LDR-G", "OCCUPIED", None, None, "Mobil #3 menempati slot G"),
        ]

    if name == "bool-esp32":
        return [
            (GATE_SENSOR, None, 4.8, None, "ESP32 Gate: SMALL 4.8m, hanya kirim length_m (otomatis MEASURED)"),
            ("US-N2", None, None, {"detected": True}, "ESP32 Langit-langit: detected=true (PASSING)"),
            ("US-N2", None, None, {"detected": False}, "ESP32 Langit-langit: detected=false (CLEAR)"),
            ("LDR-A", None, None, {"occupied": True}, "ESP32 LDR: occupied=true (OCCUPIED)"),
            ("LDR-A", None, None, {"occupied": False}, "ESP32 LDR: occupied=false (AVAILABLE)"),
        ]

    if name == "congestion-recover":
        return [
            ("US-N2", "CLEAR", None, None, "Pastikan koridor N2 lancar"),
            ("US-N3", "CLEAR", None, None, "Pastikan koridor N3 lancar"),
            (GATE_SENSOR, "MEASURED", 4.5, None, "Kendaraan 4.5m masuk ENTRY"),
            ("US-N1", "PASSING", None, None, "Tracking live: melewati N1"),
            ("US-N2", "BLOCKED", None, None, "Kemacetan di N2 -> picu auto-reroute lewat sisi kanan"),
            ("US-N3", "PASSING", None, None, "Tracking live: melewati rute alternatif N3"),
            ("US-N2", "CLEAR", None, None, "Kemacetan di N2 selesai"),
        ]

    raise ValueError(f"Skenario tidak dikenal: {name}")


SCENARIO_DESCRIPTIONS = {
    "far-slot": "Lantai 1 penuh -> mobil dipaksa ke slot jauh Lantai 2 via Ramp",
    "l2-obstacle": "Rintangan/macet di lorong N9 & N10 Lantai 2 -> uji reroute",
    "ramp-blocked": "Semua L1 penuh + Ramp ditutup -> uji NO_ROUTE & auto-recovery",
    "rush-hour": "Jam sibuk: 3 mobil masuk bergantian & mengisi slot berurutan",
    "bool-esp32": "Uji payload boolean ESP32 asli (detected/occupied true/false)",
    "congestion-recover": "Kemacetan koridor N2 -> auto-reroute lewat N3 -> lancar",
}


def run_scenario(host: str, port: int, site: str, name: str, delay_s: float) -> None:
    steps = scenario_steps(name)
    print(f"\n=== Menjalankan skenario '{name}': {SCENARIO_DESCRIPTIONS.get(name, '')} ===")
    print(f"Target broker: {host}:{port} | site={site} | total langkah={len(steps)}\n")
    for idx, (sensor, status, length_m, extra, note) in enumerate(steps, start=1):
        print(f"[{idx}/{len(steps)}] {note}")
        publish(host, port, site, sensor, status=status, length_m=length_m, extra=extra)
        if idx < len(steps) and delay_s > 0:
            time.sleep(delay_s)
    print(f"\n=== Skenario '{name}' selesai. ===")


def interactive_menu(host: str, port: int, site: str) -> None:
    print("Smart Parking MQTT Sensor Simulator (2-Floor Garage: L1 A-H, L2 I-P)")
    print(f"Broker: {host}:{port} | Site: {site}\n")

    menu = """Pilih aksi:
  1) US-ENTRY -> Ukur kendaraan KECIL (4.5 m)
  2) US-ENTRY -> Ukur kendaraan BESAR (11.2 m)
  3) US-ENTRY -> Ukur panjang kustom
  4) Sensor langit-langit (US-N1..N14 / US-RAMP-L1-L2) -> PASSING / CLEAR / BLOCKED
  5) Toggle okupansi slot LDR (A - P) -> AVAILABLE / OCCUPIED
  --- Skenario Pengujian Mendalam ---
  s1) far-slot           : L1 penuh -> rute jauh ke Lantai 2 via Ramp
  s2) l2-obstacle        : Rintangan N9/N10 di Lantai 2 -> auto-reroute
  s3) ramp-blocked       : L1 penuh + Ramp ditutup -> NO_ROUTE & recovery
  s4) rush-hour          : Jam sibuk 3 mobil masuk bergantian
  s5) bool-esp32         : Uji payload boolean ESP32 (true/false)
  s6) congestion-recover : Macet N2 -> dialihkan lewat N3 -> lancar
  r) Reset ke kondisi awal blueprint 2 lantai
  q) Keluar
"""

    scenario_map = {
        "s1": "far-slot",
        "s2": "l2-obstacle",
        "s3": "ramp-blocked",
        "s4": "rush-hour",
        "s5": "bool-esp32",
        "s6": "congestion-recover",
    }

    while True:
        print(menu)
        choice = input("Pilihan: ").strip().lower()
        try:
            if choice == "1":
                publish(host, port, site, GATE_SENSOR, "MEASURED", 4.5)
            elif choice == "2":
                publish(host, port, site, GATE_SENSOR, "MEASURED", 11.2)
            elif choice == "3":
                raw = input("Masukkan panjang kendaraan (m, contoh 4.8): ").strip().replace(",", ".")
                publish(host, port, site, GATE_SENSOR, "MEASURED", float(raw))
            elif choice == "4":
                print(f"Sensor tersedia: {', '.join(CEILING_SENSORS)}")
                sensor = input("Kode sensor: ").strip().upper()
                if sensor not in CEILING_SENSORS:
                    print("Kode sensor tidak valid.")
                    continue
                status = input("Status (PASSING / CLEAR / BLOCKED): ").strip().upper()
                if status not in {"PASSING", "CLEAR", "BLOCKED"}:
                    print("Status harus PASSING, CLEAR, atau BLOCKED.")
                    continue
                publish(host, port, site, sensor, status)
            elif choice == "5":
                slot = input(f"Slot ({', '.join(SLOT_CODES)}): ").strip().upper()
                if slot not in SLOT_CODES:
                    print("Kode slot tidak valid.")
                    continue
                status = input("Status (AVAILABLE / OCCUPIED): ").strip().upper()
                if status not in {"AVAILABLE", "OCCUPIED"}:
                    print("Status harus AVAILABLE atau OCCUPIED.")
                    continue
                publish(host, port, site, f"LDR-{slot}", status)
            elif choice in scenario_map:
                run_scenario(host, port, site, scenario_map[choice], delay_s=1.5)
            elif choice == "r":
                reset_garage_defaults(host, port, site)
            elif choice == "q":
                print("Selesai.")
                return
            else:
                print("Pilihan tidak dikenal.")
        except Exception as exc:
            print(f"[ERROR] {exc}", file=sys.stderr)
        print()


def parse_args() -> argparse.Namespace:
    parser = argparse.ArgumentParser(description="Simulator sensor MQTT Smart Parking (2-Floor Garage)")
    parser.add_argument("--host", default=DEFAULT_HOST, help="Host broker EMQX (default: 127.0.0.1)")
    parser.add_argument("--port", type=int, default=DEFAULT_PORT, help="Port broker EMQX (default: 1884)")
    parser.add_argument("--site", default=DEFAULT_SITE, help="Nama site MQTT (default: demo)")
    parser.add_argument("--sensor", help="Kode sensor: US-ENTRY, US-N1..US-N14, US-RAMP-L1-L2, LDR-A..LDR-P")
    parser.add_argument("--status", help="Status sensor: MEASURED, PASSING, CLEAR, BLOCKED, AVAILABLE, OCCUPIED")
    parser.add_argument("--length", type=float, dest="length_m", help="Panjang kendaraan (meter) untuk MEASURED")
    parser.add_argument("--scenario", choices=list(SCENARIO_DESCRIPTIONS.keys()), help="Jalankan skenario pengujian mendalam")
    parser.add_argument("--list-scenarios", action="store_true", help="Tampilkan daftar skenario pengujian")
    parser.add_argument("--reset", action="store_true", help="Reset sensor ke kondisi awal blueprint 2 lantai")
    parser.add_argument("--demo", action="store_true", help="Alias untuk --scenario congestion-recover")
    parser.add_argument("--delay", type=float, default=1.5, help="Jeda antar langkah skenario (detik)")
    return parser.parse_args()


def main() -> int:
    args = parse_args()
    if args.list_scenarios:
        for key, desc in SCENARIO_DESCRIPTIONS.items():
            print(f"  {key:20s} {desc}")
        return 0
    if args.reset:
        reset_garage_defaults(args.host, args.port, args.site)
        return 0
    if args.scenario:
        run_scenario(args.host, args.port, args.site, args.scenario, delay_s=args.delay)
        return 0
    if args.demo:
        run_scenario(args.host, args.port, args.site, "congestion-recover", delay_s=args.delay)
        return 0
    if args.sensor and args.status:
        publish(args.host, port=args.port, site=args.site, sensor_code=args.sensor, status=args.status, length_m=args.length_m)
        return 0
    if args.sensor or args.status:
        print("Gunakan --sensor dan --status bersamaan.", file=sys.stderr)
        return 2
    interactive_menu(args.host, args.port, args.site)
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
