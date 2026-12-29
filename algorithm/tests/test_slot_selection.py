import unittest

from parking_planner.slot_selection import (
    compute_heuristic,
    manhattan_distance,
    slot_score,
    slot_size_preference,
    slot_supports_vehicle,
)


class PrototypeSlotSelectionTests(unittest.TestCase):
    def test_score_keeps_manhattan_fit_and_reservation_components(self):
        distance = manhattan_distance((4, 0), (1, 2))
        self.assertEqual(distance, 5)
        self.assertEqual(slot_score(5, distance, 4.8, 2.8, 4.5, 2.0), (11.1, 1.1))
        self.assertEqual(slot_score(5, distance, 4.8, 2.8, 4.5, 2.0, True), (1011.1, 1.1))

    def test_configurable_heuristic_and_weights(self):
        self.assertEqual(compute_heuristic((0, 0), (3, 4), "manhattan"), 7)
        self.assertEqual(compute_heuristic((0, 0), (3, 4), "euclidean"), 5.0)
        self.assertEqual(compute_heuristic((0, 0), (3, 4), "zero"), 0.0)
        score, fit = slot_score(
            5, 7, 10.0, 5.0, 8.0, 5.0, True,
            access_cost_weight=2.0,
            heuristic_weight=0.5,
            fit_penalty_weight=1.5,
            reservation_penalty_value=250.0,
        )
        # 5*2.0 + 7*0.5 + 2.0*1.5 + 250.0 = 10 + 3.5 + 3 + 250 = 266.5
        self.assertEqual((score, fit), (266.5, 2.0))

    def test_prototype_class_preference_and_compatibility(self):
        self.assertLess(slot_size_preference("SMALL", "SMALL"), slot_size_preference("MEDIUM", "SMALL"))
        self.assertTrue(slot_supports_vehicle("MEDIUM", "SMALL"))
        self.assertFalse(slot_supports_vehicle("LARGE", "SMALL"))
