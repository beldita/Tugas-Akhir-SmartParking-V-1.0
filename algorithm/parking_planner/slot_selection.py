"""Slot ranking extracted from the single-floor parking prototype."""

from math import hypot


def manhattan_distance(start, target):
    return abs(start[0] - target[0]) + abs(start[1] - target[1])


def euclidean_distance(start, target):
    return hypot(start[0] - target[0], start[1] - target[1])


def compute_heuristic(start, target, metric="manhattan"):
    if metric == "zero":
        return 0.0
    if metric == "euclidean":
        return round(euclidean_distance(start, target), 4)
    return manhattan_distance(start, target)


def slot_score(
    access_cost,
    heuristic,
    slot_length,
    slot_width,
    vehicle_length,
    vehicle_width,
    reserved=False,
    *,
    access_cost_weight=1.0,
    heuristic_weight=1.0,
    fit_penalty_weight=1.0,
    reservation_penalty_value=1000.0,
):
    length_gap = max(slot_length - vehicle_length, 0)
    width_gap = max(slot_width - vehicle_width, 0)
    fit_penalty = round(length_gap + width_gap, 2)
    reservation_penalty = reservation_penalty_value if reserved else 0
    total = (
        access_cost * access_cost_weight
        + heuristic * heuristic_weight
        + fit_penalty * fit_penalty_weight
        + reservation_penalty
    )
    return round(total, 2), fit_penalty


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
