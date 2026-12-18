"""Synthetic XLSX only. All writes are confined to a temporary, isolated user home."""
import json
import os
from pathlib import Path
import re
import subprocess
import sys
import tempfile
import unittest
from xml.sax.saxutils import escape
import zipfile


SCRIPT = Path(__file__).resolve().parents[1] / "source_refresh.py"
TABS = ["Lễ tân", "Đặt phòng - Sales", "Buồng phòng", "Cấu hình hệ thống",
        "Hệ thống (Provista System)"]


def fixture(path, reports=False, text="private-note", image=b"image", bad_header=False):
    """Minimal OOXML parts, including a cell whose value is only in sharedStrings."""
    tabs = ["Danh sách BC"] if reports else TABS
    hdr = (dict(B1="STT", C1="Nhóm báo cáo", D1="Tên báo cáo ", E1="Store") if reports else
           dict(A4="Nhóm / Phân hệ", B4="Chức năng & Nghiệp vụ chi tiết",
                C4="Đánh giá từ Ringnet", D4="Đánh giá từ PMS", E4="Hạn hoàn thành"))
    if bad_header:
        hdr["D1" if reports else "B4"] = "wrong"
    cells = "".join(f'<c r="{k}" t="inlineStr"><is><t>{escape(v)}</t></is></c>'
                    for k, v in hdr.items())
    cell = "D2" if reports else "B5"
    sheets = []
    links = ['<Relationship Id="s" Type="sharedStrings" Target="sharedStrings.xml"/>']
    with zipfile.ZipFile(path, "w") as book:
        book.writestr("[Content_Types].xml", '<Types><Override PartName="/xl/workbook.xml" '
                      'ContentType="application/vnd.openxmlformats-officedocument.'
                      'spreadsheetml.sheet.main+xml"/></Types>')
        book.writestr("xl/sharedStrings.xml", f"<sst><si><t>{escape(text)}</t></si></sst>")
        for n, name in enumerate(tabs, 1):
            sheets.append(f'<sheet name="{name}" r:id="t{n}"/>')
            part = f"worksheets/sheet{n}.xml"
            links.append(f'<Relationship Id="t{n}" Type="worksheet" Target="{part}"/>')
            book.writestr("xl/" + part, f"<worksheet><sheetData><row>{cells}</row>"
                          f'<row><c r="{cell}" t="s"><v>0</v></c></row></sheetData></worksheet>')
        book.writestr("xl/workbook.xml", '<workbook xmlns:r="urn:rel"><sheets>' + "".join(sheets)
                      + "</sheets></workbook>")
        book.writestr("xl/_rels/workbook.xml.rels", "<Relationships>" + "".join(links) + "</Relationships>")
        if reports:
            book.writestr("xl/media/image1.png", image)


class RefreshTest(unittest.TestCase):
    def setUp(self):
        temp = tempfile.TemporaryDirectory()
        self.addCleanup(temp.cleanup)
        self.home = Path(temp.name).resolve()
        self.env = dict(os.environ, HOME=str(self.home), USERPROFILE=str(self.home))
        self.env.pop("PMS_CONTEXT_SOURCES", None)
        self.store = self.home / "PMS-Worktrees/PMS-ContextLocal/sources"
        self.checklist = self.home / "a.xlsx"
        self.reports = self.home / "b.xlsx"
        fixture(self.checklist)
        fixture(self.reports, True)

    def cli(self, *args, code=0):
        result = subprocess.run(
            [sys.executable, "-I", "-B", "-X", "utf8", SCRIPT, *args,
             "--checklist", self.checklist, "--reports", self.reports],
            cwd=self.home, capture_output=True, encoding="utf-8", env=self.env)
        out = result.stdout + result.stderr
        self.assertEqual(result.returncode, code, out)
        self.assertNotIn("Traceback", out)
        self.assertNotIn("private-note", out)
        if code:
            self.assertIn("STOP:", out)
        return out

    def compare(self):
        out = self.cli("compare")
        return re.search(r"Snapshot: ([a-f0-9]{16})", out)[1]

    def test_read_only_confirm_then_immutable(self):
        key = self.compare()
        self.cli("pin", code=2)
        self.cli("pin", "--confirm", "wrong", code=2)
        self.assertFalse(self.store.exists())
        self.assertIn("$env:PMS_CONTEXT_SOURCES", self.cli("pin", "--confirm", key))
        dest = self.store / key
        before = {p.name: p.read_bytes() for p in dest.iterdir()}
        self.assertEqual(set(before), {"manifest.json", "reports.xlsx", "checklist.xlsx"})
        self.assertEqual(before["reports.xlsx"], self.reports.read_bytes())
        self.assertEqual(json.loads(before["manifest.json"])["snapshot_id"], key)
        self.env["PMS_CONTEXT_SOURCES"] = str(dest)
        self.assertIn("SAME", self.cli("pin", "--confirm", key))
        fixture(self.reports, True, text="private-note-changed", image=b"changed")
        out = self.cli("compare")
        self.assertIn("reports: CHANGED", out)
        self.assertIn("tab XML + chuỗi: 1 -> 1, khác: 1", out)
        self.assertIn("media: 1 -> 1, khác: 1", out)
        self.cli("pin", "--confirm", key, code=2)
        new = self.compare()
        self.assertNotEqual(new, key)
        self.cli("pin", "--confirm", new, "--previous", dest)
        self.assertTrue((self.store / new / "manifest.json").is_file())
        self.assertEqual(before, {p.name: p.read_bytes() for p in dest.iterdir()})

    def test_bad_zip_headers_wrong_role_and_no_data(self):
        self.checklist.write_bytes(b"not a zip")
        self.cli("compare", code=2)
        fixture(self.checklist, bad_header=True)
        self.cli("compare", code=2)
        fixture(self.checklist, text="")
        self.cli("compare", code=2)
        fixture(self.checklist, reports=True)
        self.cli("compare", code=2)
        self.assertFalse(self.store.exists())

    def test_no_overwrite_or_fallback_on_tamper(self):
        key = self.compare()
        self.cli("pin", "--confirm", key)
        dest = self.store / key
        fixture(dest / "reports.xlsx", True, text="private-note-tampered")
        self.cli("pin", "--confirm", key, code=2)
        self.cli("compare", "--previous", dest, code=2)
        self.env["PMS_CONTEXT_SOURCES"] = str(self.home / "missing")
        self.cli("compare", code=2)

    def test_reject_git_destination(self):
        key = self.compare()
        (self.home / "PMS-Worktrees/.git").mkdir(parents=True)
        self.cli("pin", "--confirm", key, code=2)
        self.assertFalse(self.store.exists())


if __name__ == "__main__":
    unittest.main()
