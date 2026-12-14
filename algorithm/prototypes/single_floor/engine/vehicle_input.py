import random

from engine.parking_state import classify_vehicle, create_vehicle_record, load_system_input


VEHICLE_TEMPLATES = {
    "SMALL": {"length_m": (4.0, 4.99), "width_m": (2.0, 2.0)},
    "LARGE": {"length_m": (5.0, 5.5), "width_m": (3.0, 3.0)},
}


def read_vehicle_sensor():
    simulated_class = random.choice(list(VEHICLE_TEMPLATES))
    template = VEHICLE_TEMPLATES[simulated_class]
    length_m = round(random.uniform(*template["length_m"]), 2)
    width_m = round(random.uniform(*template["width_m"]), 2)
    print(
        "[SENSOR] Kendaraan terdeteksi:",
        f"panjang={length_m} m, lebar={width_m} m",
    )
    return length_m, width_m


def create_vehicle_input(mode="AUTO", vehicle_payload=None):
    if vehicle_payload:
        length_m = float(vehicle_payload["length_m"])
        width_m = float(vehicle_payload["width_m"])
        vehicle_id = vehicle_payload.get("vehicle_id", "VH-MANUAL")
        entry_node = vehicle_payload.get("entry_node", "Entrance")
        source = vehicle_payload.get("source", "api")
    elif mode == "AUTO":
        length_m, width_m = read_vehicle_sensor()
        vehicle_id = f"VH-{random.randint(100, 999)}"
        entry_node = "Entrance"
        source = "simulator"
    else:
        length_m = float(input("Masukkan panjang kendaraan (meter): "))
        width_m = float(input("Masukkan lebar kendaraan (meter): "))
        vehicle_id = input("Masukkan ID kendaraan: ").strip() or "VH-MANUAL"
        entry_node = input("Node masuk [Entrance]: ").strip() or "Entrance"
        source = "manual"

    vehicle = classify_vehicle(length_m, width_m)
    return {
        "vehicle_id": vehicle_id,
        "entry_node": entry_node,
        "length_m": vehicle["length_m"],
        "width_m": vehicle["width_m"],
        "vehicle_type": vehicle["vehicle_type"],
        "source": source,
    }


def update_parking_system(mode="AUTO", vehicle_payload=None):
    print("--- Modul 1: Vehicle Sensor Interface ---")
    payload = create_vehicle_input(mode=mode, vehicle_payload=vehicle_payload)
    create_vehicle_record(payload)
    print(
        "[SISTEM] Data kendaraan masuk queue:",
        f"{payload['vehicle_id']} tipe={payload['vehicle_type']}",
    )
    return payload


def get_current_vehicle():
    return load_system_input()


if __name__ == "__main__":
    update_parking_system(mode="AUTO")
