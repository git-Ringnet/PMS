"""Đọc một dòng từ bản xuất XLSX cục bộ, không chạy công thức hay truy cập liên kết."""

import argparse
import hashlib
import io
import json
import os
from pathlib import Path
import posixpath
import re
import sys
import unicodedata
from urllib.parse import unquote
import xml.etree.ElementTree as ET
import zipfile
import zlib


ROOT = Path(__file__).resolve().parents[2]
MAX_ROW = 1_048_576


def require(ok, message):
    if not ok:
        raise ValueError(message)


def xml(book, name):
    data = book.read(name)
    require(b"<!DOCTYPE" not in data, "XML có DTD không được hỗ trợ.")
    return ET.fromstring(data)


def relationships(book, part):
    folder, filename = posixpath.split(part)
    path = posixpath.join(folder, "_rels", filename + ".rels")
    if path not in book.namelist():
        return {}
    result = {}
    for entry in xml(book, path):
        if entry.get("TargetMode") == "External":
            continue
        target = unquote(entry.attrib["Target"])
        name = posixpath.normpath(posixpath.join(folder, target)).lstrip("/")
        result[entry.attrib["Id"]] = (entry.attrib["Type"].rsplit("/", 1)[-1], name)
    return result


def coordinate(address):
    col, row = re.fullmatch(r"([A-Z]{1,3})([1-9]\d*)", address).groups()
    return col, int(row)


def column(number):
    require(1 <= number <= 16384, "Cột ảnh không hợp lệ.")
    label = ""
    while number:
        number, digit = divmod(number - 1, 26)
        label = chr(65 + digit) + label
    return label


def rich_text(node):
    return "".join(t.text or "" for t in node.iterfind(".//{*}t"))


def cell_content(cell, strings):
    kind = cell.get("t")
    value = cell.findtext("{*}v") or None
    if kind == "inlineStr":
        value = rich_text(cell)
    elif kind == "s" and value is not None:
        value = strings[int(value)]
    elif kind == "b":
        value = "TRUE" if value == "1" else "FALSE"
    formula = cell.findtext("{*}f")
    return value, "=" + formula if formula else None


def find_cells(sheet, strings, query):
    """Return candidate addresses only. The same text can label several tasks."""
    def normalize(value):
        text = unicodedata.normalize("NFD", value.casefold().replace("đ", "d"))
        return " ".join("".join(c for c in text if not unicodedata.combining(c)).split())

    needle = normalize(query)
    require(needle, "Cần nội dung để tìm.")
    matches = []
    for cell in sheet.iterfind(".//{*}c"):
        value, _ = cell_content(cell, strings)
        if value and needle in normalize(value):
            address = cell.attrib["r"]
            coordinate(address)
            matches.append(address)
    return matches


def read_cells(book, sheet, links, strings, row, header, warnings):
    """Resolve merged values via the top-left cell, including headers spanning columns."""
    merges = {}
    headers = []
    needed = set()
    for item in sheet.iterfind(".//{*}mergeCell"):
        ref = item.attrib["ref"]
        first, last = ref.split(":")
        left, top = coordinate(first)
        right, bottom = coordinate(last)
        if top <= row <= bottom:
            merges[left] = first, ref
            needed.add(first)
        if top <= header <= bottom:
            headers.append((left, right, first))
            needed.add(first)

    comments = {}
    for kind, path in links.values():
        if kind.lower() in ("comments", "threadedcomment"):
            for item in xml(book, path).iterfind(".//*[@ref]"):
                text = rich_text(item) or item.findtext("{*}text")
                if text:
                    comments.setdefault(item.get("ref"), []).append(text)

    values = {}
    for cell in sheet.iterfind(".//{*}c"):
        address = cell.attrib["r"]
        _, line = coordinate(address)
        if line in (row, header) or address in needed:
            value, formula = cell_content(cell, strings)
            if value or formula:
                values[address] = (value, formula)
            if line == row and (cell.get("vm") or re.search(r"(?:DISP)?IMAGE\(", formula or "", re.I)):
                warnings.append(f"{address} có thể chứa ảnh trong ô, cần đối chiếu nguồn.")
            if line == row and cell.find("{*}f") is not None and not formula:
                warnings.append(f"{address} có công thức dùng chung, cần đối chiếu nguồn.")

    def order(col):
        return len(col), col

    columns = {col for col, line in map(coordinate, values.keys() | comments.keys()) if line == row}
    columns.update(merges)
    cells = []
    for col in sorted(columns, key=order):
        address = f"{col}{row}"
        source, merged = merges.get(col, (address, None))
        value, formula = values.get(source, (None, None))
        comment = "\n".join(comments.get(address) or comments.get(source) or []) or None
        if not (value or formula or comment):
            continue
        label = f"{col}{header}"
        for left, right, first in headers:
            if order(left) <= order(col) <= order(right):
                label = first
                break
        cells.append(dict(address=address, source=source, merged=merged,
                          header=values.get(label, (None,))[0], value=value,
                          formula=formula, comment=comment))
    return cells


def marker(anchor, tag):
    point = anchor.find("{*}" + tag)
    line = int(point.findtext("{*}row")) + 1
    col = column(int(point.findtext("{*}col")) + 1)
    return f"{col}{line}", line, int(point.findtext("{*}rowOff", "0"))


def read_images(book, sheet, links, row, warnings):
    fmt = sheet.find("{*}sheetFormatPr")
    default = float(fmt.get("defaultRowHeight", "15")) if fmt is not None else 15
    heights = {int(r.get("r")): 0 if r.get("hidden") == "1" else float(r.get("ht", default))
               for r in sheet.iterfind(".//{*}row") if r.get("r") and (r.get("ht") or r.get("hidden"))}
    images = []
    for kind, path in links.values():
        if kind != "drawing":
            continue
        media = relationships(book, path)
        for anchor in xml(book, path):
            blips = anchor.findall(".//{*}blip")
            if not blips:
                continue
            style = anchor.tag.split("}")[-1]
            if style not in ("oneCellAnchor", "twoCellAnchor"):
                warnings.append("Có ảnh không định vị được theo dòng. Kiểm tra tab gốc.")
                continue
            start, first, offset = marker(anchor, "from")
            if row < first:
                continue
            end = None
            if style == "twoCellAnchor":
                end, last, stop = marker(anchor, "to")
                if row > last or (row == last > first and stop == 0):
                    continue
                spans_rows = last > first + 1 or (last > first and stop > 0)
            else:
                # One-cell anchors use EMU dimensions (12,700 EMU per point).
                bottom = (offset + int(anchor.find("{*}ext").get("cy"))) / 12700
                spans_rows = bottom > heights.get(first, default)
                if row > first:
                    points = default * (row - first)
                    points += sum(h - default for i, h in heights.items() if first <= i < row)
                    if points >= bottom:
                        continue
            if spans_rows or row != first:
                warnings.append(f"Có ảnh neo tại {start} có thể phủ nhiều dòng. Kiểm tra trên bản gốc.")
            for blip in blips:
                rid = next((v for k, v in blip.items() if k.endswith("}embed")), None)
                relation, name = media.get(rid, (None, ""))
                if relation != "image" or not name.startswith("xl/media/") or name not in book.namelist():
                    warnings.append(f"Không đọc được ảnh nhúng tại {start}. Không mở liên kết ngoài.")
                    continue
                images.append(dict(anchor=start, type=style, end=end, media=name, path=None))
    if not images:
        warnings.append("Không tìm thấy ảnh nhúng theo dòng. Kiểm tra ảnh trong ô và Google Sheets gốc.")
    return images


def export_images(book, images, target, warnings):
    parent = target.parent.resolve(strict=True)
    require(target.name not in ("", ".", "..") and parent.is_dir(), "Thư mục đích không hợp lệ.")
    require(not parent.is_relative_to(ROOT) and
            not any((p / ".git").exists() for p in (parent, *parent.parents)),
            "Thư mục xuất ảnh phải nằm ngoài repo.")
    directory = parent / target.name
    require(not directory.exists(), "Thư mục xuất ảnh phải là thư mục mới.")
    directory.mkdir(mode=0o700)
    for number, image in enumerate(images, 1):
        data = book.read(image["media"])
        ext = next((ext for sig, ext in [(b"\x89PNG\r\n\x1a\n", "png"), (b"\xff\xd8\xff", "jpg"),
                                         (b"GIF87a", "gif"), (b"GIF89a", "gif")] if data.startswith(sig)), None)
        if not ext:
            warnings.append(f"Ảnh tại {image['anchor']} không phải PNG, JPEG hoặc GIF. Bỏ qua xuất.")
            continue
        dest = directory / f"{number:03d}-{image['anchor']}.{ext}"
        with dest.open("xb") as stream:
            stream.write(data)
        image["path"] = str(dest)


def read(args):
    require(args.file, "Cần --file hoặc PMS_EXCEL_FILE.")
    file = Path(args.file).resolve(strict=True)
    require(file.is_file() and file.suffix.lower() == ".xlsx", "Cần tệp .xlsx.")
    require(file.stat().st_size <= 128 * 1024**2, "Tệp vượt 128 MiB.")
    data = file.read_bytes()
    digest = hashlib.sha256(data).hexdigest()
    require(args.sha256 is None or args.sha256.lower() == digest, "Sai SHA-256.")
    result = dict(file=str(file), sha256=digest)
    with zipfile.ZipFile(io.BytesIO(data)) as book:
        require(sum(f.file_size for f in book.infolist()) <= 512 * 1024**2,
                "Dữ liệu giải nén vượt 512 MiB.")
        workbook = "xl/workbook.xml"
        tabs = {s.attrib["name"]: s for s in xml(book, workbook).iterfind(".//{*}sheet")}
        if args.list:
            require(not args.images_dir and args.row is None, "--list không nhận dòng hoặc --images-dir.")
            return dict(result, sheets=list(tabs))
        require(args.sheet in tabs, "Thiếu hoặc sai tên tab. Dùng --list để kiểm tra.")
        if args.find is not None:
            require(args.row is None and not args.images_dir, "--find không nhận dòng hoặc --images-dir.")
        else:
            require(args.row and 1 <= args.row <= MAX_ROW and 1 <= args.header <= MAX_ROW,
                    "Cần dòng và tiêu đề từ 1 đến 1048576.")
        links = relationships(book, workbook)
        rid = next(v for k, v in tabs[args.sheet].items() if k.endswith("}id"))
        kind, path = links[rid]
        require(kind == "worksheet", "Tab không phải trang dữ liệu.")
        sheet = xml(book, path)
        shared = next((p for k, p in links.values() if k == "sharedStrings"), None)
        strings = [rich_text(item) for item in xml(book, shared)] if shared else []
        if args.find is not None:
            return dict(result, sheet=args.sheet, matches=find_cells(sheet, strings, args.find))
        sources = relationships(book, path)
        warnings = []
        if any(n.lower().startswith(("xl/richdata/", "xl/cellimages.")) for n in book.namelist()):
            warnings.append("Tệp có thể chứa ảnh trong ô chưa được hỗ trợ. Kiểm tra bản gốc.")
        cells = read_cells(book, sheet, sources, strings, args.row, args.header, warnings)
        images = read_images(book, sheet, sources, args.row, warnings)
        require(cells or images, "Dòng trống hoặc không tồn tại.")
        if args.images_dir:
            export_images(book, images, args.images_dir, warnings)
        return dict(result, sheet=args.sheet, row=args.row, header=args.header,
                    cells=cells, images=images, warnings=warnings)


def main():
    parser = argparse.ArgumentParser(description=__doc__, allow_abbrev=False)
    parser.add_argument("row", nargs="?", type=int)
    parser.add_argument("--file", default=os.getenv("PMS_EXCEL_FILE"))
    parser.add_argument("--sheet", default=os.getenv("PMS_EXCEL_SHEET"))
    parser.add_argument("--header", type=int, default=1)
    parser.add_argument("--sha256")
    parser.add_argument("--images-dir", type=Path)
    mode = parser.add_mutually_exclusive_group()
    mode.add_argument("--list", action="store_true", help="Liệt kê tên tab")
    mode.add_argument("--find", help="Tìm địa chỉ ô theo một cụm từ trong tab")
    parser.add_argument("--json", action="store_true")
    args = parser.parse_args()
    try:
        result = read(args)
    except ValueError as exc:
        parser.error(str(exc))
    except (OSError, RuntimeError, zipfile.BadZipFile, zlib.error, ET.ParseError, LookupError,
            AttributeError, StopIteration, TypeError, OverflowError):
        parser.error("Không đọc được XLSX hoặc thư mục đích. Kiểm tra đường dẫn, quyền và cấu trúc tệp.")
    if args.json:
        print(json.dumps(result, ensure_ascii=False))
        return
    print(result["file"], "| SHA-256", result["sha256"])
    if args.list:
        print(*result["sheets"], sep="\n")
        return
    if args.find is not None:
        print(args.sheet, "|", len(result["matches"]), "ô khớp", *result["matches"])
        return
    print(f"{args.sheet} | Dòng {args.row} | Tiêu đề {args.header}")
    for c in result["cells"]:
        print(c["address"], c["header"] or "", "|", c["value"] or "", c["formula"] or "")
        if c["merged"]:
            print("  Ô gộp", c["merged"])
        if c["comment"]:
            print("  Ghi chú", c["comment"])
    for img in result["images"]:
        print("Ảnh", img["anchor"], img["type"], img["end"] or "", img["path"] or img["media"])
    for warning in result["warnings"]:
        print("Lưu ý", warning)


if __name__ == "__main__":
    sys.stdout.reconfigure(encoding="utf-8")
    main()
