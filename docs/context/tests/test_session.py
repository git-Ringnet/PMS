"""Regression tests for PMS session scope and local fallback; no app, Excel, or writes."""
from pathlib import Path
import sys
import unittest
from unittest.mock import patch

sys.path.insert(0, str(Path(__file__).resolve().parents[1]))
import session


class SessionNavigation(unittest.TestCase):
    def test_aliases_and_alternatives(self):
        lookup = session.lookup
        self.assertIn("housekeeping", lookup.keywords("Buồng phòng"))
        self.assertIn("checkoutRoom", lookup.keywords("Trả phòng hàng loạt"))
        self.assertTrue(lookup.ambiguous("Trả phòng hoặc buồng phòng"))
        self.assertFalse(lookup.ambiguous("Thanh toán khi trả phòng"))
        self.assertEqual(lookup.keywords("   "), [])

    @patch.object(session.ctx, "linked", return_value=False)
    @patch.object(session.pms_graph, "_cached", return_value=None)
    @patch.object(session.pms_graph, "ensure")
    def test_stale_graph_not_rebuilt(self, ensure, cached, linked):
        messages, edges = session.verified_graph(["a.php"], "new source", "head", ["checkout"])
        self.assertIn("không dùng", messages[0])
        self.assertEqual(edges, [])
        ensure.assert_not_called()

    @patch.object(session.ctx, "linked", return_value=False)
    @patch.object(session.pms_graph, "_cached",
                  return_value={"covered": 1, "files": 1, "nodes": 3, "edges": 2})
    @patch.object(session.pms_graph, "neighbors", return_value=["direct edge"])
    def test_graph_aliases_passed_individually(self, neighbors, cached, linked):
        _, edges = session.verified_graph(["a.php"], "source", "head",
                                         ["checkout", "checkoutRoom", "checkoutBooking"])
        self.assertEqual(edges, ["direct edge"])
        self.assertTrue(all(len(c.args[1]) == 1 for c in neighbors.call_args_list))

    @patch.object(session.pms_map, "lookup", return_value=["source"])
    def test_prefer_exact_endpoint_scope(self, lookup):
        irrelevant = dict(method="GET", url="/outlets", controller="OutletController",
                          action="index", access=["config.housekeeping.*"], services=[], at="api:10")
        relevant = dict(method="GET", url="/housekeeping/rooms", controller="HousekeepingController",
                        action="index", access=[], services=[], at="api:40")
        session.api_candidates({"routes": [irrelevant, relevant], "services": []}, ["housekeeping"])
        self.assertEqual(lookup.call_args.args[0]["routes"], [relevant])


if __name__ == "__main__":
    unittest.main()
