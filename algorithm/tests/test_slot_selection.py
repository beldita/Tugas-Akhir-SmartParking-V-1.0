import unittest

from parking_planner.slot_selection import (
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

    def test_prototype_class_preference_and_compatibility(self):
        self.assertLess(slot_size_preference("SMALL", "SMALL"), slot_size_preference("MEDIUM", "SMALL"))
        self.assertTrue(slot_supports_vehicle("MEDIUM", "SMALL"))
        self.assertFalse(slot_supports_vehicle("LARGE", "SMALL"))
