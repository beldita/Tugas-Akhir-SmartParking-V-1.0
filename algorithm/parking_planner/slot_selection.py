"""Slot ranking extracted from the single-floor parking prototype."""


def manhattan_distance(start, target):
    return abs(start[0] - target[0]) + abs(start[1] - target[1])


def slot_score(access_cost, heuristic, slot_length, slot_width, vehicle_length, vehicle_width, reserved=False):
    length_gap = max(slot_length - vehicle_length, 0)
    width_gap = max(slot_width - vehicle_width, 0)
    fit_penalty = round(length_gap + width_gap, 2)
    reservation_penalty = 1000 if reserved else 0
    return round(access_cost + heuristic + fit_penalty + reservation_penalty, 2), fit_penalty


def slot_size_preference(slot_type, vehicle_type):
    preference = {
        "SMALL": {"SMALL": 0, "MEDIUM": 1, "LARGE": 2},
        "MEDIUM": {"MEDIUM": 0, "LARGE": 1},
        "LARGE": {"LARGE": 0},
    }
    return preference.get(vehicle_type, {}).get(slot_type, 99)


def slot_supports_vehicle(slot_type, vehicle_type):
    compatibility = {
        "SMALL": {"SMALL"},
        "MEDIUM": {"SMALL", "MEDIUM"},
        "LARGE": {"LARGE"},
    }
    return vehicle_type in compatibility.get(slot_type, set())
