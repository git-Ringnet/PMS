"""Exercise the real handoff CLI against disposable per-user storage, never project memory."""
import json
import os
from pathlib import Path
import subprocess
import sys
import tempfile
import unittest
from unittest.mock import patch

ROOT = Path(__file__).resolve().parents[3]
SCRIPT = ROOT / "docs/context/pms_handoff.py"
sys.path.insert(0, str(SCRIPT.parent))
import pms_handoff


class HandoffTest(unittest.TestCase):
    def setUp(self):
        temp = tempfile.TemporaryDirectory()
        self.addCleanup(temp.cleanup)
        self.local = Path(temp.name).resolve()
        env = patch.dict(os.environ, HOME=str(self.local), USERPROFILE=str(self.local),
                         LOCALAPPDATA=str(self.local / "virtual-local-one"))
        env.start()
        self.addCleanup(env.stop)

    def cli(self, *args, expected=0):
        result = subprocess.run([sys.executable, "-I", "-B", "-X", "utf8", SCRIPT, *args],
                                cwd=ROOT, capture_output=True, encoding="utf-8")
        self.assertEqual(expected, result.returncode, result.stderr)
        self.assertNotIn("Traceback", result.stderr)
        return None if expected else json.loads(result.stdout)

    def record(self, status, *args, task="PMS-TEST"):
        return self.cli("record", task, "--summary", "Bàn giao thử", "--tests", status,
                        "--evidence", "Kết quả thử cục bộ", "--next", "Đối chiếu lại", *args)

    def test_empty_and_preview_never_write(self):
        self.assertEqual([], self.cli("recent"))
        note = self.record("untested")
        self.assertEqual("untested", note["tests"])
        self.assertEqual(64, len(note["code"]))
        self.assertEqual([], list(self.local.iterdir()))

    def test_new_note_never_overwrites_or_converts_failure_to_done(self):
        first = self.record("fail", "--write", "--protect", "Giữ hành vi cũ")
        second = self.record("blocked", "--write", "--snapshot", "deadbeef" * 2)
        self.record("untested", "--write", task="NEXT-PMS-TEST")
        self.assertEqual([second, first], self.cli("recent", "pms-test"))
        self.assertEqual(3, len(list(self.local.rglob("*.json"))))
        lines = pms_handoff.recent(code_hash="0" * 64)
        for line, label in zip(lines, ["Chưa chạy", "Bị chặn", "Lỗi"]):
            self.assertIn(label, line)
            self.assertIn("mã đã đổi", line)
            self.assertNotIn("Đạt", line)
        self.assertEqual(3, len(lines))

    def test_reject_invalid_and_missing_evidence(self):
        for task, extra in [("../PMS", ["--evidence", "x"]), ("TEST", []),
                            ("TEST", ["--evidence", "  "]), ("TEST", ["--evidence", "token=fake"]),
                            ("TEST", ["--evidence", "x", "--snapshot", "bad"])]:
            with self.subTest(task=task, extra=extra):
                self.cli("record", task, "--summary", "x", "--tests", "pass",
                         "--next", "y", "--write", *extra, expected=2)
        self.assertEqual([], list(self.local.iterdir()))

    def test_sandbox_localappdata_does_not_change_storage(self):
        note = self.record("untested", "--write")
        base = self.local / ("AppData/Local" if os.name == "nt" else ".local/share")
        self.assertTrue(pms_handoff.folder().is_relative_to(base))
        self.assertFalse((self.local / "virtual-local-one").exists())
        with patch.dict(os.environ, LOCALAPPDATA=str(self.local / "virtual-local-two")):
            self.assertEqual([note], self.cli("recent", "PMS-TEST"))
        self.assertFalse((self.local / "virtual-local-two").exists())

    def test_handoff_path_does_not_follow_directory_links(self):
        parent = pms_handoff.folder().parent.parent
        parent.parent.mkdir(parents=True)
        elsewhere = self.local / "not-the-handoff-directory"
        elsewhere.mkdir()
        try:
            parent.symlink_to(elsewhere, target_is_directory=True)
        except OSError:
            if os.name != "nt":
                raise
            # Windows junctions also redirect descendants and need no symlink privilege.
            subprocess.run(["cmd.exe", "/d", "/c", "mklink", "/J", parent, elsewhere],
                           check=True, capture_output=True)
        self.cli("recent", expected=2)
        self.cli("record", "PMS-TEST", "--summary", "x", "--tests", "untested",
                 "--evidence", "x", "--next", "y", "--write", expected=2)
        self.assertEqual([], list(elsewhere.iterdir()))

    def test_invalid_record_never_claims_pass(self):
        path = pms_handoff.folder()
        path.mkdir(parents=True)
        (path / "fake-TEST.json").write_text('{"tests":"pass"}', encoding="utf-8")
        self.cli("recent", expected=2)
        self.assertIn("Không đọc được", pms_handoff.recent()[0])


if __name__ == "__main__":
    unittest.main()
