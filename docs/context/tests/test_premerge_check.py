"""Small checks for the local gate's scope and evidence rules; no app or database."""
import json
from pathlib import Path
from runpy import run_path
from tempfile import TemporaryDirectory
import unittest


gate = run_path(str(Path(__file__).resolve().parents[1] / "premerge_check.py"))
scopes, evidence, Blocked = (gate[name] for name in ("scopes", "evidence", "Blocked"))


class PremergeCheckTest(unittest.TestCase):
    def test_shared_route_requires_checkout_backend_and_integration(self):
        self.assertEqual(scopes(["backend/routes/api.php"]), (["backend", "integration"], True))

    def test_checkout_ui_has_evidence_requirements(self):
        self.assertEqual(scopes(["frontend/src/pages/frontdesk/CheckoutPage.vue"]),
                         (["frontend", "frontend-build"], True))

    def test_tooling_and_docs_are_not_app_changes(self):
        self.assertEqual(scopes(["docs/context/premerge_check.py", ".codex/PROJECT_MEMORY.md"]),
                         ([], False))

    def test_unknown_paths_are_not_silently_accepted(self):
        self.assertEqual(scopes(["compose.prod.yml"]), (["integration"], False))

    def test_evidence_must_match_fingerprint_and_show_actual_checks(self):
        self.assertEqual(evidence(None, "new", ["backend"], Path.cwd()), {"backend"})
        with TemporaryDirectory() as folder:
            path = Path(folder) / "evidence.json"
            root = Path(folder).resolve() / "repo"
            record = {"fingerprint": "old", "checks": {"backend": {
                "result": "passed", "command": "isolated test", "checks": 1}}}
            path.write_text(json.dumps(record), encoding="utf-8")
            with self.assertRaises(Blocked):
                evidence(path, "new", ["backend"], root)
            record["fingerprint"] = "new"
            record["checks"]["backend"]["checks"] = 0
            path.write_text(json.dumps(record), encoding="utf-8")
            self.assertEqual(evidence(path, "new", ["backend"], root), {"backend"})
            record["checks"]["backend"]["checks"] = 1
            path.write_text(json.dumps(record), encoding="utf-8")
            self.assertEqual(evidence(path, "new", ["backend", "integration"], root), {"integration"})
            self.assertFalse(evidence(path, "new", ["backend"], root))


if __name__ == "__main__":
    unittest.main()
