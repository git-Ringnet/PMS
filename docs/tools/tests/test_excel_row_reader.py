"""Exercise the isolated CLI with generated workbooks only. Run without -I for fixture dependencies."""
from hashlib import sha256
import json
import os
from pathlib import Path
import shutil
import subprocess
import sys
import tempfile
import unittest

from openpyxl import Workbook
from openpyxl.comments import Comment
from openpyxl.drawing.image import Image as Picture
from openpyxl.drawing.spreadsheet_drawing import AnchorMarker, TwoCellAnchor
from PIL import Image


SCRIPT = Path(__file__).resolve().parents[1] / "excel_row_reader.py"
SHEET = "Lễ tân"
TASK = "Trả phòng hàng loạt"


def make_workbook(folder):
    book = Workbook()
    book.active.title = "Báo cáo"
    book.active["B246"] = "Sai tab"
    sheet = book.create_sheet(SHEET)
    sheet.append(["Mã", "Nghiệp vụ", "Tổng", "Nhóm", "Ảnh"])
    sheet["B2"] = "Tên yêu cầu"
    sheet["A246"] = "FO-CHK-BULK"
    sheet["B246"] = TASK
    sheet["B246"].comment = Comment("Chỉ trả phòng đã chọn", "Test")
    sheet["C246"] = "=SUM(1,2)"
    sheet.merge_cells("D245:D246")
    sheet["D245"] = "Đăng ký"
    sheet["B346"] = "Báo cáo khác"

    # Drawing markers are zero-based. The second image starts one row earlier.
    anchors = {
        "red": "E246",
        "green": TwoCellAnchor(_from=AnchorMarker(col=5, row=244), to=AnchorMarker(col=6, row=246)),
        "blue": "E300",
    }
    for color, anchor in anchors.items():
        png = folder / f"{color}.png"
        Image.new("RGB", (8, 8), color).save(png)
        sheet.add_image(Picture(str(png)), anchor)
    path = folder / "Bản kiểm thử.xlsx"
    book.save(path)
    book.close()
    return path


class ExcelRowReaderTest(unittest.TestCase):
    def setUp(self):
        temp = tempfile.TemporaryDirectory()
        self.addCleanup(temp.cleanup)
        self.folder = Path(temp.name).resolve()
        self.xlsx = make_workbook(self.folder)
        self.digest = sha256(self.xlsx.read_bytes()).hexdigest()
        self.source = ("--file", self.xlsx, "--sheet", SHEET)

    def cli(self, *args, code=0, env=None, script=SCRIPT):
        settings = os.environ.copy()
        settings.pop("PMS_EXCEL_FILE", None)
        settings.pop("PMS_EXCEL_SHEET", None)
        settings.update(env or {})
        run = subprocess.run(
            [sys.executable, "-I", "-B", "-X", "utf8", script, *args],
            cwd=self.folder, env=settings, capture_output=True, encoding="utf-8", timeout=30,
        )
        output = run.stdout + run.stderr
        self.assertNotIn("Traceback", output)
        self.assertEqual(run.returncode, code, output)
        if code:
            self.assertTrue(output.strip())
            return output
        return json.loads(run.stdout) if "--json" in args else run.stdout

    def test_list_sheets_before_selecting(self):
        result = self.cli("--list", "--file", self.xlsx, "--json")
        self.assertEqual(result["sheets"], ["Báo cáo", SHEET])
        self.assertNotIn(TASK, json.dumps(result, ensure_ascii=False))

    def test_cells_formula_comment_and_vertical_merge(self):
        result = self.cli("246", *self.source, "--sha256", self.digest, "--json")
        self.assertEqual(Path(result["file"]).name, self.xlsx.name)
        self.assertEqual(result["sha256"], self.digest)
        self.assertEqual((result["sheet"], result["row"], result["header"]), (SHEET, 246, 1))
        cells = {cell["address"]: cell for cell in result["cells"]}
        self.assertEqual(cells["B246"]["header"], "Nghiệp vụ")
        self.assertEqual(cells["B246"]["value"], TASK)
        self.assertIn("Chỉ trả phòng đã chọn", cells["B246"]["comment"])
        self.assertEqual(cells["C246"]["formula"], "=SUM(1,2)")
        self.assertEqual(cells["D246"]["value"], "Đăng ký")
        self.assertEqual(cells["D246"]["source"], "D245")
        self.assertEqual(cells["D246"]["merged"], "D245:D246")
        self.assertEqual(sha256(self.xlsx.read_bytes()).hexdigest(), self.digest)

    def test_environment_and_explicit_overrides(self):
        env = {"PMS_EXCEL_FILE": str(self.xlsx), "PMS_EXCEL_SHEET": SHEET}
        result = self.cli("246", "--header", "2", "--json", env=env)
        self.assertEqual(result["header"], 2)
        cell = next(c for c in result["cells"] if c["address"] == "B246")
        self.assertEqual(cell["header"], "Tên yêu cầu")
        text = self.cli("246", *self.source, env={"PMS_EXCEL_FILE": "missing.xlsx", "PMS_EXCEL_SHEET": "Báo cáo"})
        self.assertIn(TASK, text)
        self.assertNotIn("Sai tab", text)

    def test_image_anchors_overlap_and_safe_export(self):
        output = self.folder / "Ảnh kiểm thử"
        result = self.cli("246", *self.source, "--images-dir", output, "--json")
        pictures = {item["anchor"]: item for item in result["images"]}
        self.assertEqual(set(pictures), {"E246", "F245"})
        self.assertEqual(pictures["E246"]["type"], "oneCellAnchor")
        self.assertEqual(pictures["F245"]["type"], "twoCellAnchor")
        self.assertEqual(pictures["F245"]["end"], "G247")
        self.assertTrue(result["warnings"])
        for anchor, color in (("E246", "red"), ("F245", "green")):
            exported = Path(pictures[anchor]["path"]).resolve()
            self.assertEqual(exported.parent, output)
            self.assertEqual(exported.read_bytes(), (self.folder / f"{color}.png").read_bytes())
        self.assertEqual(len(list(output.iterdir())), 2)

    def test_unrelated_row_has_no_images(self):
        result = self.cli("346", *self.source, "--json")
        self.assertEqual(result["images"], [])
        self.assertIsInstance(result["warnings"], list)
        self.assertTrue(result["warnings"])
        self.assertTrue(all(isinstance(warning, str) for warning in result["warnings"]))
        self.assertNotIn(TASK, json.dumps(result, ensure_ascii=False))

    def test_export_rejects_existing_folder_and_repository(self):
        existing = self.folder / "existing"
        existing.mkdir()
        marker = existing / "keep.txt"
        marker.write_bytes(b"keep")
        self.cli("246", *self.source, "--images-dir", existing, code=2)
        self.assertEqual(list(existing.iterdir()), [marker])
        self.assertEqual(marker.read_bytes(), b"keep")
        # A disposable repo layout catches regressions without writing to the worktree.
        repo = self.folder / "repo"
        script = repo / "docs" / "tools" / SCRIPT.name
        script.parent.mkdir(parents=True)
        shutil.copyfile(SCRIPT, script)
        self.cli("246", *self.source, "--images-dir", repo / "images", script=script, code=2)
        self.assertFalse((repo / "images").exists())

    def test_changed_version_and_moved_task(self):
        new = self.folder / "new.xlsx"
        book = Workbook()
        book.active.title = SHEET
        book.active["B1"] = "Nghiệp vụ"
        book.active["B247"] = TASK
        book.save(new)
        book.close()
        source = ("--file", new, "--sheet", SHEET)
        self.cli("247", *source, "--sha256", self.digest, code=2)
        self.cli("246", *source, code=2)
        self.assertIn(TASK, self.cli("247", *source))
        self.assertEqual(self.cli("--find", TASK, *source, "--json")["matches"], ["B247"])

    def test_find_returns_coordinates_only(self):
        result = self.cli("--find", "TRA phong   hang loat", *self.source, "--json")
        self.assertEqual(result["matches"], ["B246"])
        self.assertEqual(result["sha256"], self.digest)
        self.assertNotIn(TASK, json.dumps(result, ensure_ascii=False))
        self.assertEqual(self.cli("--find", "không khớp", *self.source, "--json")["matches"], [])
        for args in [("--find", " "), ("--list", "--find", TASK), ("246", "--find", TASK)]:
            self.cli(*args, *self.source, code=2)

    def test_wrong_digest_prevents_output(self):
        output = self.folder / "rejected"
        response = self.cli("246", *self.source, "--sha256", "0" * 64, "--images-dir", output, code=2)
        self.assertNotIn(TASK, response)
        self.assertFalse(output.exists())

    def test_missing_or_invalid_input(self):
        bad = self.folder / "bad.xlsx"
        bad.write_bytes(b"not an xlsx")
        for args in [
            ("246",), ("246", "--file", self.xlsx), ("246", "--sheet", SHEET),
            ("246", "--file", "missing.xlsx", "--sheet", SHEET),
            ("246", "--file", bad, "--sheet", SHEET),
            ("246", "--file", self.xlsx, "--sheet", "Unknown"),
            ("0", *self.source), ("1048577", *self.source),
            ("246", *self.source, "--header", "0"), ("246", *self.source, "--sha256", "xyz"),
        ]:
            with self.subTest(args=args):
                self.assertNotIn(TASK, self.cli(*args, code=2))


if __name__ == "__main__":
    unittest.main()
