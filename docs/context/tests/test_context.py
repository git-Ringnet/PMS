"""CLI checks run in the current worktree, without creating Git objects."""
import json
import os
from pathlib import Path
import subprocess
import sys
import tempfile
import unittest


ROOT = Path(__file__).resolve().parents[3]
SCRIPT = ROOT / "docs/context/context.py"
TASK = "FO-CHK-BULK"


def git(*args):
    return subprocess.check_output(
        ["git", "--no-optional-locks", *args], cwd=ROOT, encoding="utf-8"
    ).strip()


class ContextTest(unittest.TestCase):
    def cli(self, *args, cwd=ROOT, code=0, sources=None):
        env = os.environ.copy()
        env.pop("PMS_CONTEXT_SOURCES", None)
        if sources:
            env["PMS_CONTEXT_SOURCES"] = str(sources)
        run = subprocess.run(
            [sys.executable, "-I", "-B", "-X", "utf8", SCRIPT, *args],
            cwd=cwd, env=env, capture_output=True, encoding="utf-8",
        )
        result = run.stdout + run.stderr
        self.assertEqual(run.returncode, code, result)
        self.assertNotIn("Traceback", result)
        if code:
            self.assertIn("STOP:", result)
        return result

    def test_project_matches_current_checkout(self):
        before = git("status", "--short", "--branch")
        output = self.cli("project")
        self.assertIn(git("rev-parse", "HEAD"), output)
        self.assertIn(git("branch", "--show-current"), output)
        self.assertIn("frontend/tests", output)
        self.assertEqual(before, git("status", "--short", "--branch"))

    def test_find_includes_frontend_tests(self):
        output = self.cli("find", "CHECKOUT-single-GUEST-547")
        self.assertIn("frontend/tests/checkout-single-guest-547.test.js", output)
        self.assertIn(git("rev-parse", "HEAD"), output)

    def test_local_checkout_doc_once(self):
        doc = ".codex/docs/frontdesk_checkout/checkout_rules.md"
        output = self.cli("find", "checkout_rules")
        expected = bool(git("ls-files", "--", doc)) or (ROOT / doc).is_file()
        self.assertEqual(output.count(doc), int(expected), output)

    def test_wrong_working_directory(self):
        self.cli("project", cwd=ROOT / "docs", code=2)

    def test_missing_or_invalid_inputs(self):
        for args in [("find",), ("find", " "), ("find", "*.env"), (TASK,), ("unknown",)]:
            with self.subTest(args=args):
                self.cli(*args, code=2)

    def test_bad_manifest_and_fake_files(self):
        with tempfile.TemporaryDirectory() as folder:
            manifest = Path(folder) / "manifest.json"
            for bad in ("{", "null", "[]", "{}"):
                manifest.write_text(bad, encoding="utf-8")
                self.cli(TASK, sources=folder, code=2)
            data = {"snapshot_id": "b46fea2d3b4f1d6c", "task": TASK,
                    "anchor": "Lễ tân!B246", "sources": {}}
            for src in ("checklist", "reports"):
                data["sources"][src] = {"sha256": "0" * 64}
                (Path(folder) / (src + ".xlsx")).write_bytes(b"fake")
            manifest.write_text(json.dumps(data), encoding="utf-8")
            self.cli(TASK, "--sources", folder, code=2)

    @unittest.skipUnless(os.getenv("PMS_CONTEXT_SOURCES"), "Cần bộ Excel ghim bên ngoài")
    def test_real_pin(self):
        sources = os.environ["PMS_CONTEXT_SOURCES"]
        output = self.cli(TASK, sources=sources)
        self.assertIn(git("rev-parse", "HEAD"), output)
        self.assertIn("2 XLSX SHA-256 OK", output)
        self.assertIn("Lễ tân!B246", output)
        self.assertIn("submitCheckout", output)
        self.cli(TASK, "--sources", sources, sources="missing")

    @unittest.skipUnless(os.getenv("PMS_CONTEXT_SOURCES"), "Cần bộ Excel ghim bên ngoài")
    def test_read_pinned_row(self):
        output = self.cli(TASK, "--read", sources=os.environ["PMS_CONTEXT_SOURCES"])
        row = json.loads(output.splitlines()[-1])
        self.assertEqual((row["sheet"], row["row"], row["header"]), ("Lễ tân", 246, 4))
        self.assertTrue(any(cell["address"] == "B246" and cell["value"] for cell in row["cells"]))
        self.assertEqual(len(row["images"]), 0)


if __name__ == "__main__":
    unittest.main()
