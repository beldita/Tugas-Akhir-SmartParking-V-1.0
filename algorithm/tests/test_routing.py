import unittest

from app.routing import Edge, Node, astar, dijkstra


class RoutingTests(unittest.TestCase):
    def setUp(self):
        self.nodes = {
            "ENTRY": Node("ENTRY", 0, 0),
            "L1-RAMP": Node("L1-RAMP", 1, 0),
            "L2-RAMP": Node("L2-RAMP", 1, 1),
            "SLOT": Node("SLOT", 2, 1),
        }
        self.edges = [
            Edge("ENTRY-L1", "ENTRY", "L1-RAMP", 1),
            Edge("L1-L2", "L1-RAMP", "L2-RAMP", 2),
            Edge("L2-SLOT", "L2-RAMP", "SLOT", 1),
        ]

    def test_astar_reaches_second_floor(self):
        cost, path = astar("ENTRY", "SLOT", self.nodes, self.edges, set())
        self.assertEqual(cost, 4)
        self.assertEqual(path, ["ENTRY", "L1-RAMP", "L2-RAMP", "SLOT"])

    def test_dijkstra_excludes_blocked_connector(self):
        cost, nodes, edges = dijkstra("ENTRY", "SLOT", self.edges, {"L1-L2"})
        self.assertIsNone(cost)
        self.assertEqual(nodes, [])
        self.assertEqual(edges, [])


if __name__ == "__main__":
    unittest.main()
