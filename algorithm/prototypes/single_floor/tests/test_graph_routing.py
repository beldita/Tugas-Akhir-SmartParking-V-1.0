import json
import unittest

from engine.route_planning import dijkstra
from engine.parking_state import (
    GRAPH_AUDIT_SPEC,
    get_graph_audit_report,
    get_reachability_report,
    load_parking_map,
    reset_database,
    validate_graph,
)


class GraphRoutingAuditTests(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        reset_database()

    def test_graph_validation_has_no_errors(self):
        self.assertEqual(validate_graph(), [])

    def test_all_audited_corridors_match_direction_contract(self):
        report = get_graph_audit_report()
        failed = [corridor for corridor in report["corridors"] if corridor["status"] != "PASS"]
        self.assertEqual(
            failed,
            [],
            msg=json.dumps(failed, indent=4),
        )
        self.assertEqual(len(report["corridors"]), len(GRAPH_AUDIT_SPEC))

    def test_every_slot_is_reachable_from_entrance(self):
        report = get_reachability_report()
        unreachable = [slot for slot in report["slots"] if not slot["reachable"]]
        self.assertEqual(
            unreachable,
            [],
            msg=json.dumps(unreachable, indent=4),
        )

    def test_dijkstra_returns_a_route_for_each_slot(self):
        map_data = load_parking_map()
        for slot_id in sorted(map_data["nodes"]):
            with self.subTest(slot_id=slot_id):
                cost, route_nodes = dijkstra("Entrance", slot_id, map_data, blocked_edges=[])
                self.assertTrue(route_nodes)
                self.assertEqual(route_nodes[0], "Entrance")
                self.assertEqual(route_nodes[-1], slot_id)
                self.assertGreaterEqual(cost, 0)


if __name__ == "__main__":
    unittest.main()
