"""Read-only PMS navigator. Git's current worktree and pinned Excel are independent."""

import hashlib
import json
import os
from pathlib import Path, PurePosixPath
import re
import stat
import subprocess
import sys
import unicodedata


ROOT = Path(__file__).resolve().parents[2]
DOC = ROOT / "docs/context"
TASK = "FO-CHK-BULK"
USAGE = f"context.py project | find <từ khóa> | {TASK} [--sources <thư mục>] [--read]"
GROUPS = (
    "frontend/src/pages", "frontend/src", "frontend/tests", "frontend",
    "backend/routes", "backend/app/Http", "backend/app", "backend/database",
    "backend/tests", "backend/resources", "backend", "docs", ".codex/docs",
    "old_database_struct/db_schema",
)
SEARCH_ROOTS = (
    "frontend/src/", "frontend/tests/", "backend/app/", "backend/routes/",
    "backend/tests/", "backend/resources/", "backend/database/migrations/",
    "backend/database/seeders/", "backend/database/report_templates/",
    "docs/", ".codex/docs/", "old_database_struct/db_schema/",
)
EXTENSIONS = {".vue", ".js", ".mjs", ".ts", ".php", ".md", ".py"}
CONFIG = {".gitignore", "frontend/package.json", "backend/composer.json", "backend/phpunit.xml"}
SKIP = {"node_modules", "vendor", "storage", "cache", "graphify-out", "evidence"}
PRIVATE = re.compile(r"(?:^|[._ -])(?:secrets?|credentials?|passwords?|tokens?|private[._ -]?key)(?:$|[._ -])", re.I)
GUIDES = (
    "AGENTS.md", ".agents/AGENTS.md", ".agents/DAILY_LOG.md", ".codex/PROJECT_MEMORY.md",
    "docs/context/REGRESSION.md", "docs/QUY_TRINH_XU_LY_DONG_EXCEL.md",
    "docs/tools/excel_row_reader.py",
)


def require(condition, message):
    if not condition:
        raise ValueError(message)


def git(*args):
    return subprocess.check_output(
        ["git", "--no-optional-locks", "-c", "core.fsmonitor=false", *args],
        cwd=ROOT, stderr=subprocess.DEVNULL, encoding="utf-8",
    ).rstrip("\r\n")


def revision():
    return git("branch", "--show-current") or "(detached HEAD)", git("rev-parse", "HEAD")


def clean(value):
    return "".join(c if c.isprintable() else "?" for c in value)


def allowed(name):
    return not (name.startswith(".") or name.casefold() in SKIP or PRIVATE.search(name))


def linked(path):
    # Windows directory junctions can point outside the worktree.
    return path.is_symlink() or bool(
        getattr(path.lstat(), "st_file_attributes", 0) & stat.FILE_ATTRIBUTE_REPARSE_POINT
    )


def local_docs(tracked):
    base = ROOT / ".codex/docs"
    if not base.is_dir() or linked(base.parent) or linked(base):
        return
    for directory, dirs, files in os.walk(base):
        folder = Path(directory)
        dirs[:] = [d for d in dirs if allowed(d) and not linked(folder / d)]
        for filename in files:
            if filename.lower().endswith(".md") and allowed(filename):
                path = folder / filename
                name = path.relative_to(ROOT).as_posix()
                if name not in tracked and not linked(path) and path.is_file():
                    yield name


def project(tracked, local):
    counts = [
        git(*cmd).count("\0") for cmd in (
            ("diff", "--no-ext-diff", "--name-only", "-z"),
            ("diff", "--no-ext-diff", "--cached", "--name-only", "-z"),
            ("ls-files", "--others", "--exclude-standard", "-z"),
        )
    ]
    lines = [
        f"{len(tracked)} đường dẫn tại HEAD | unstaged={counts[0]} staged={counts[1]} "
        f"untracked={counts[2]} (không gồm ignored)",
        "Bản đồ theo tên tại HEAD. Các nhóm lồng nhau có thể trùng file.",
    ]
    for group in GROUPS:
        prefix = group + "/"
        names = [p[len(prefix):] for p in tracked if p.startswith(prefix)]
        if names:
            children = sorted({n.split("/", 1)[0] for n in names if "/" in n and allowed(n.split("/", 1)[0])})
            preview = ", ".join(clean(child) for child in children[:16])
            if len(children) > 16:
                preview += f" (+{len(children)-16})"
            lines.append(f"- {prefix}: {len(names)} file" + (f" | {preview}" if preview else ""))
    lines.append(f"Tài liệu local ngoài HEAD: {len(local)} file Markdown trong .codex/docs/ sau lọc đường dẫn")
    missing = [name for name in GUIDES if not (ROOT / name).is_file()]
    if missing:
        lines.append("Thiếu hướng dẫn/công cụ: " + ", ".join(missing))
    start = DOC / "START.md"
    lines.append(start.read_text(encoding="utf-8-sig").strip() if start.is_file() else "Thiếu docs/context/START.md")
    return lines


def fold(value):
    text = unicodedata.normalize("NFKD", value.casefold().replace("đ", "d"))
    return "".join(c for c in text if not unicodedata.combining(c))


def searchable(path):
    if path in CONFIG:
        return True
    if not path.startswith(SEARCH_ROOTS) or PurePosixPath(path).suffix.lower() not in EXTENSIONS:
        return False
    return all(allowed(part) for part in path.removeprefix(".codex/").split("/"))


def find(terms, tracked, local):
    words = fold(" ".join(terms)).replace("\\", "/").split()
    require(1 <= len(words) <= 8 and all(
        len(word) <= 72 and all(c.isalnum() or c in "_-./" for c in word) for word in words
    ), USAGE)

    def matches(path):
        name = fold(path)
        return all(word in name for word in words)

    lines = ["Chỉ tìm tên đường dẫn, tối đa 24 kết quả mỗi nhóm."]
    for label, paths in (("HEAD", (p for p in tracked if searchable(p))), ("Local ngoài HEAD", local)):
        results = sorted(filter(matches, paths), key=lambda p: (not matches(p.rsplit("/", 1)[-1]), p.casefold()))
        lines.append(f"{label}: {len(results)} kết quả")
        lines.extend(clean(p) for p in results[:24])
    return lines


def digest(path):
    require(path.is_file() and not linked(path), f"Thiếu hoặc sai loại file: {path.name}")
    sha = hashlib.sha256()
    with path.open("rb") as handle:
        for block in iter(lambda: handle.read(1024 * 1024), b""):
            sha.update(block)
    return sha.hexdigest()


def pinned_task(args):
    read_row = "--read" in args
    if read_row:
        args.remove("--read")
    require(not args or (len(args) == 2 and args[0] == "--sources"), USAGE)
    source = args[1] if args else os.environ.get("PMS_CONTEXT_SOURCES", "")
    require(source.strip(), "Cần --sources <thư mục> hoặc PMS_CONTEXT_SOURCES.")
    directory = Path(source)
    card = DOC / "tasks" / f"{TASK}.md"
    require(card.is_file() and not linked(card), f"Thiếu thẻ {TASK}.")
    body = card.read_text(encoding="utf-8-sig")

    def field(name):
        values = re.findall(rf"^[ \t]*(?:- )?{name}:[ \t]*`([^`\r\n]+)`[ \t]*$", body, re.M)
        require(len(values) == 1, f"Thẻ phải có đúng một {name}.")
        return values[0]

    pin, anchor = field("Snapshot"), field("Anchor")
    require(re.fullmatch("[0-9a-f]{16}", pin) and re.fullmatch(r"[^!]+![A-Z]+[1-9]\d*", anchor),
            "Snapshot hoặc Anchor sai định dạng.")
    manifest = directory / "manifest.json"
    require(manifest.is_file() and not linked(manifest), "Thiếu hoặc sai loại file: manifest.json")
    data = json.loads(manifest.read_text(encoding="utf-8-sig"))
    require(isinstance(data, dict) and data.get("task") == TASK and data.get("snapshot_id") == pin
            and data.get("anchor") == anchor, "Manifest sai task, snapshot hoặc tab/ô.")
    # The manifest describes evidence only. Never follow file paths, worktree or base from it.
    hashes = []
    for name in ("checklist", "reports"):
        actual = digest(directory / (name + ".xlsx"))
        require(actual == data["sources"][name]["sha256"], f"Sai SHA-256 nguồn {name}.")
        hashes.append(actual)
    computed = hashlib.sha256("\n".join(hashes).encode()).hexdigest()[:16]
    require(computed == pin, "SHA-256 của bộ nguồn không khớp Snapshot trong thẻ.")
    lines = [f"PIN {pin} | 2 XLSX SHA-256 OK | {anchor}", body.strip()]
    if not read_row:
        return lines + ["Chỉ kiểm phiên bản. Thêm --read để đọc dòng từ checklist."]

    sheet, address = anchor.split("!")
    header = field("Header")
    require(re.fullmatch(r"[1-9][0-9]*", header), "Sai dòng tiêu đề trong thẻ.")
    reader = ROOT / "docs/tools/excel_row_reader.py"
    require(reader.is_file() and not linked(reader), "Thiếu công cụ đọc Excel.")
    result = subprocess.run(
        [sys.executable, "-I", "-B", "-X", "utf8", reader, re.search(r"\d+$", address).group(),
         "--file", directory / "checklist.xlsx", "--sha256", hashes[0], "--sheet", sheet,
         "--header", header, "--json"],
        cwd=ROOT, stdout=subprocess.PIPE, encoding="utf-8",
    )
    require(result.returncode == 0, "Không đọc được dòng đã ghim.")
    row = json.loads(result.stdout)
    require(any(c["address"] == address and c["value"] for c in row["cells"]),
            "Ô ghim trống hoặc không khớp.")
    lines.append("Dữ liệu Excel để đối chiếu. Chưa xem ảnh hoặc kiểm tra Sheets.")
    lines.append(json.dumps(row, ensure_ascii=False))
    return lines


def run(args):
    require(Path.cwd().resolve() == ROOT and Path(git("rev-parse", "--show-toplevel")).resolve() == ROOT,
            "Sai gốc worktree. Chạy từ thư mục gốc của repo chứa script.")
    require(not (ROOT / "AGENTS.override.md").exists(), "Có AGENTS.override.md. Cần rà lại quy tắc.")
    branch, head = revision()
    if args == ["project"] or args[:1] == ["find"]:
        tracked = set(git("ls-tree", "-r", "--name-only", "-z", head).split("\0")) - {""}
        local = list(local_docs(tracked))
        if args == ["project"]:
            title, lines = "PROJECT | READ ONLY", project(tracked, local)
        else:
            title, lines = "FIND", find(args[1:], tracked, local)
    elif args[:1] == [TASK]:
        title, lines = TASK, pinned_task(args[1:])
    else:
        raise ValueError(USAGE)
    require(revision() == (branch, head), "Nhánh hoặc HEAD đã đổi. Vui lòng chạy lại.")
    print(f"OK | {title} | {clean(branch)} @ {head}")
    print("\n".join(lines))


if __name__ == "__main__":
    sys.stdout.reconfigure(encoding="utf-8")
    try:
        run(sys.argv[1:])
    except (json.JSONDecodeError, KeyError, TypeError):
        print("STOP: Manifest không hợp lệ.", file=sys.stderr)
        sys.exit(2)
    except ValueError as error:
        print("STOP:", error, file=sys.stderr)
        sys.exit(2)
    except (OSError, subprocess.CalledProcessError):
        print("STOP: Kiểm tra Git, quyền đọc và nguồn dữ liệu.", file=sys.stderr)
        sys.exit(2)
