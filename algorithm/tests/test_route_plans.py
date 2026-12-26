import unittest

from app.main import RoutePlanRequest, create_route_plan


class RoutePlanContractTests(unittest.TestCase):
    def test_selects_nearest_compatible_available_slot(self):
        request = RoutePlanRequest.model_validate(
            {
                "topology_revision": "revision-42",
                "origin_node_id": "ENTRY",
                "nodes": [
                    {"id": "ENTRY", "x": 0, "y": 0},
                    {"id": "COMPACT", "x": 1, "y": 0},
                    {"id": "LARGE", "x": 2, "y": 0},
                ],
                "edges": [
                    {
                        "id": "entry-compact",
                        "source": "ENTRY",
                        "target": "COMPACT",
                        "distance_m": 1,
                    },
                    {
                        "id": "entry-large",
                        "source": "ENTRY",
                        "target": "LARGE",
                        "distance_m": 2,
                    },
                ],
                "slots": [
                    {
                        "id": "S-COMPACT",
                        "anchor_node_id": "COMPACT",
                        "status": "AVAILABLE",
                        "vehicle_types": ["CAR"],
                        "length_m": 4,
                        "width_m": 2,
                    },
                    {
                        "id": "S-LARGE",
                        "anchor_node_id": "LARGE",
                        "status": "AVAILABLE",
                        "vehicle_types": ["CAR"],
                        "length_m": 6,
                        "width_m": 3,
                    },
                ],
                "vehicle": {"vehicle_type": "CAR", "length_m": 4.5, "width_m": 2},
            }
        )

        response = create_route_plan(request)

        self.assertEqual(response["status"], "SUCCESS")
        self.assertEqual(response["topology_revision"], "revision-42")
        self.assertEqual(response["selected_slot_id"], "S-LARGE")
        self.assertEqual(response["route"]["nodes"], ["ENTRY", "LARGE"])
