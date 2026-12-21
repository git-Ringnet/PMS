"""Compare two local PMS exports; only pin --confirm ID publishes a new external snapshot."""
import argparse
from datetime import datetime, timezone
from hashlib import sha256
from io import BytesIO
import json
import os
from pathlib import Path
import re
import sys
import tempfile
import xml.etree.ElementTree as ET
import zipfile
import zlib

HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[1]
sys.path.insert(0, str(ROOT / "docs/tools"))
import excel_row_reader as xlsx

STORE = Path.home() / "PMS-Worktrees/PMS-ContextLocal/sources"
ROLES = ("checklist", "reports")
HEADERS = {
    "checklist": (("Lễ tân", "Đặt phòng - Sales", "Buồng phòng", "Cấu hình hệ thống",
                   "Hệ thống (Provista System)"), "A4 B4 C4 D4 E4",
                  ("Nhóm / Phân hệ", "Chức năng & Nghiệp vụ chi tiết", "Đánh giá từ Ringnet",
                   "Đánh giá từ PMS", "Hạn hoàn thành")),
    "reports": (("Danh sách BC",), "B1 C1 D1 E1", ("STT", "Nhóm báo cáo", "Tên báo cáo", "Store")),
}


class Stop(Exception):
    pass


def check(ok, reason):
    if not ok:
        raise Stop(reason)


def local(path):
    """Reject redirects and storing exports in any enclosing Git checkout."""
    path = path.absolute()
    check(path.resolve() == path and not path.is_relative_to(ROOT)
          and not any((p / ".git").exists() for p in (path, *path.parents)),
          "Dùng đường dẫn thật ngoài Git, không qua liên kết.")
    return path


def read_file(path, limit):
    check(path.is_file() and not path.is_symlink() and path.stat().st_size <= limit,
          "Thiếu tệp, liên kết hoặc tệp quá lớn.")
    with path.open("rb") as stream:
        data = stream.read(limit + 1)
    check(0 < len(data) <= limit, "Tệp rỗng hoặc quá lớn.")
    return data


def inspect(data, role):
    """Only parse OOXML; never extract, execute formulas, or follow external links."""
    tabs, addresses, expected = HEADERS[role]
    sheets, media, extras = {}, {}, {}
    with zipfile.ZipFile(BytesIO(data)) as book:
        entries = book.infolist()
        check(len(entries) <= 10000 and sum(i.file_size for i in entries) <= 512 * 1024**2
              and len({i.filename.casefold() for i in entries}) == len(entries)
              and all(not (i.flag_bits & 1) and not i.filename.lower().endswith("vbaproject.bin")
                      and i.file_size <= 32 * 1024**2 for i in entries)
              and book.testzip() is None, "ZIP lỗi, trùng, mã hóa, có macro hoặc quá lớn.")
        wb = "xl/workbook.xml"
        check(any(e.get("PartName") == "/" + wb and e.get("ContentType") ==
                  "application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"
                  for e in xlsx.xml(book, "[Content_Types].xml")), "Không phải XLSX chuẩn.")
        links = xlsx.relationships(book, wb)
        shared = next((p for k, p in links.values() if k == "sharedStrings"), None)
        strings = [xlsx.rich_text(s) for s in xlsx.xml(book, shared)] if shared else []
        for tab in xlsx.xml(book, wb).iterfind(".//{*}sheet"):
            name = tab.attrib["name"]
            rid = next(v for k, v in tab.items() if k.endswith("}id"))
            kind, part = links[rid]
            check(kind == "worksheet" and name not in sheets, "Tab trùng hoặc không hợp lệ.")
            sheet = xlsx.xml(book, part)
            check(sheet.tag.split("}")[-1] == "worksheet", "Sai loại trang dữ liệu.")
            digest = sha256(book.read(part))
            cells = {}
            has_data = False
            data_col, first_line = ("B", 5) if role == "checklist" else ("D", 2)
            for cell in sheet.iterfind(".//{*}c"):
                addr = cell.attrib["r"]
                if cell.get("t") == "s":
                    index = int(cell.findtext("{*}v"))
                    check(0 <= index < len(strings), "Sai tham chiếu chuỗi.")
                    # A change in sharedStrings.xml need not change worksheet XML.
                    digest.update(strings[index].encode() + b"\0")
                if name == tabs[0] and not has_data and addr.startswith(data_col):
                    col, row = xlsx.coordinate(addr)
                    if col == data_col and row >= first_line:
                        has_data = bool(xlsx.cell_content(cell, strings)[0])
                if name in tabs and addr in addresses.split():
                    check(addr not in cells and cell.find("{*}f") is None, "Tiêu đề trùng hoặc có công thức.")
                    value, _ = xlsx.cell_content(cell, strings)
                    cells[addr] = " ".join((value or "").split())
            if name == tabs[0]:
                check(has_data, f"{role}: thiếu dữ liệu dưới tiêu đề.")
            if name in tabs:
                check(tuple(cells.get(a) for a in addresses.split()) == expected,
                      f"{role}: tiêu đề thay đổi, cần xác minh lại.")
            sheets[name] = digest.digest()
        check(set(tabs) <= sheets.keys(), f"{role}: nhầm tệp hoặc thiếu tab bắt buộc.")
        for path in book.namelist():
            if path.startswith("xl/media/"):
                media[path] = sha256(book.read(path)).digest()
            elif path.startswith(("xl/drawings/", "xl/comments", "xl/threadedComments/",
                                  "xl/worksheets/_rels/")):
                extras[path] = sha256(book.read(path)).digest()
    return sheets, media, extras


def snapshot(paths, previous=None):
    files, hashes, stats = {}, {}, {}
    for role, path in zip(ROLES, paths):
        check(path.suffix.lower() == ".xlsx" and not path.name.startswith("~$"), "Cần hai tệp .xlsx.")
        files[role] = read_file(local(path), 128 * 1024**2)
        hashes[role] = sha256(files[role]).hexdigest()
        stats[role] = inspect(files[role], role)
    check(hashes["checklist"] != hashes["reports"], "Không dùng cùng tệp cho cả hai vai trò.")
    key = sha256("\n".join(hashes[r] for r in ROLES).encode()).hexdigest()[:16]
    if previous is not None:
        manifest = json.loads(read_file(previous / "manifest.json", 2 * 1024**2))
        check(previous.name == manifest["snapshot_id"] == key
              and all(manifest["sources"][r]["sha256"] == hashes[r] for r in ROLES),
              "Snapshot cũ sai mã hoặc SHA-256. Không ghi đè.")
    return key, hashes, stats, files


def baseline(flag):
    if flag is not None or "PMS_CONTEXT_SOURCES" in os.environ:
        return local(flag if flag is not None else Path(os.environ["PMS_CONTEXT_SOURCES"]))
    card = (HERE / "tasks/FO-CHK-BULK.md").read_text(encoding="utf-8-sig")
    ids = re.findall(r"^- Snapshot: \x60([0-9a-f]{16})\x60\s*$", card, re.M)
    check(len(ids) == 1, "Không xác định được mốc mặc định. Dùng --previous.")
    path = local(STORE / ids[0])
    return path if path.exists() else None


def load(directory):
    return snapshot([directory / (r + ".xlsx") for r in ROLES], directory)


def publish(key, hashes, files):
    store = local(STORE)
    dest = local(store / key)
    if dest.exists():
        check(load(dest)[1] == hashes, "Snapshot đích khác. Không ghi đè.")
        print("Đã có snapshot khớp; không ghi lại.")
    else:
        store.mkdir(mode=0o700, parents=True, exist_ok=True)
        manifest = dict(snapshot_id=key, imported_at=datetime.now(timezone.utc).isoformat(),
                        same_export_batch=None,
                        sources={r: dict(sha256=hashes[r], exported_at=None) for r in ROLES})
        with tempfile.TemporaryDirectory(dir=store) as temp:
            stage = Path(temp) / key
            stage.mkdir(mode=0o700)
            for role in ROLES:
                (stage / (role + ".xlsx")).write_bytes(files[role])
            (stage / "manifest.json").write_text(json.dumps(manifest, indent=2), encoding="utf-8")
            check(load(stage)[1] == hashes, "Bản sao sai SHA-256.")
            stage.rename(dest)
        print("Đã tạo snapshot ngoài Git; không đổi thẻ task.")
    print("Để chọn trong PowerShell hiện tại:")
    print("$env:PMS_CONTEXT_SOURCES = '" + str(dest).replace("'", "''") + "'")


def main():
    parser = argparse.ArgumentParser(description=__doc__, allow_abbrev=False)
    parser.add_argument("action", choices=["compare", "pin"])
    parser.add_argument("--checklist", required=True, type=Path)
    parser.add_argument("--reports", required=True, type=Path)
    parser.add_argument("--previous", type=Path, help="Thư mục snapshot trước, mặc định theo biến phiên hoặc thẻ FO.")
    parser.add_argument("--confirm", help="Mã bộ nguồn từ compare, chỉ dùng với pin.")
    args = parser.parse_args()
    check((args.action == "pin") == (args.confirm is not None), "Chỉ pin mới cần --confirm <mã>.")
    old = baseline(args.previous)
    old_key, old_hashes, old_stats = load(old)[:3] if old else ("none", {}, {})
    key, hashes, stats, files = snapshot((args.checklist, args.reports))
    print(f"Previous: {old_key} | Snapshot: {key}")
    for role in ROLES:
        state = ("SAME" if hashes[role] == old_hashes[role] else "CHANGED") if old else "NEW"
        print(f"{role}: {state} | SHA-256 {hashes[role]}")
        for i, label in enumerate(("tab XML + chuỗi", "media", "ảnh/ghi chú/liên kết (phần XML)")):
            new = stats[role][i]
            if old:
                before = old_stats[role][i]
                changes = sum(new.get(p) != before.get(p) for p in new.keys() | before.keys())
                print(f"  {label}: {len(before)} -> {len(new)}, khác: {changes}")
            else:
                print(f"  {label}: {len(new)}")
    print("Tự kiểm tra đợt xuất, vị trí, nội dung, công thức, ghi chú và ảnh trước khi đổi nguồn.")
    if args.action == "pin":
        check(args.confirm == key, "Mã xác nhận sai hoặc nguồn đã đổi. Chạy lại compare.")
        publish(key, hashes, files)
    else:
        print(f"Chỉ đọc. Nếu duyệt, thay compare bằng pin và thêm --confirm {key}")


if __name__ == "__main__":
    try:
        main()
    except Stop as exc:
        print(f"STOP: {exc}", file=sys.stderr)
        sys.exit(2)
    except (OSError, RuntimeError, ValueError, LookupError, TypeError, AttributeError, StopIteration,
            ET.ParseError, zipfile.BadZipFile, zlib.error, OverflowError):
        print("STOP: Kiểm tra đường dẫn, quyền, cấu trúc XLSX và manifest.", file=sys.stderr)
        sys.exit(2)
