import unittest

from app.main import RoutePathRequest, create_route_path


class RoutePathContractTests(unittest.TestCase):
    def test_returns_no_route_when_connector_is_blocked(self):
        request = RoutePathRequest.model_validate(
            {
                "topology_revision": "demo-v1",
                "origin_node_id": "L1-ENTRY",
                "target_node_id": "L2-SLOT",
                "nodes": [
                    {"id": "L1-ENTRY", "x": 0, "y": 0},
                    {"id": "RAMP", "x": 1, "y": 0},
                    {"id": "L2-SLOT", "x": 1, "y": 1},
                ],
                "edges": [
                    {"id": "entry-ramp", "source": "L1-ENTRY", "target": "RAMP", "distance_m": 1},
                    {"id": "ramp-l2", "source": "RAMP", "target": "L2-SLOT", "distance_m": 1},
                ],
                "blocked_edge_ids": ["ramp-l2"],
            }
        )
        self.assertEqual(create_route_path(request)["status"], "NO_ROUTE")
