"""Bàn giao cục bộ giữa Codex/Gemini. Không ghi dữ liệu khách, bí mật hoặc nội dung Excel."""
import argparse
import hashlib
import json
import os
from datetime import datetime, timezone
from pathlib import Path
import re
import subprocess
import sys
import uuid

HERE = Path(__file__).resolve().parent
sys.path.insert(0, str(HERE))  # Also support Python -I.
import context as ctx
from pms_sources import code_snapshot


STATES = {"pass": "Đạt (tự khai)", "fail": "Lỗi", "untested": "Chưa chạy", "blocked": "Bị chặn"}


def folder():
    # Worktrees of this clone share notes; independent clones do not.
    common = (ctx.ROOT / ctx.git("rev-parse", "--git-common-dir")).resolve()
    key = hashlib.sha256(os.fsencode(os.path.normcase(common))).hexdigest()[:20]
    # Codex's Windows sandbox virtualizes LOCALAPPDATA per invocation.
    base = Path.home() / ("AppData/Local" if os.name == "nt" else ".local/share")
    path = base / "PMSContext" / "handoffs" / key
    ctx.require(path.is_absolute() and path.resolve() == path and not path.is_relative_to(ctx.ROOT),
                "Thư mục bàn giao phải nằm ngoài repo, không qua liên kết.")
    return path


def task_id(value):
    if not re.fullmatch(r"[A-Za-z0-9][A-Za-z0-9._-]{0,79}", value):
        raise argparse.ArgumentTypeError("Cần mã task, không dùng đường dẫn.")
    return value.upper()


def text(value):
    value = value.strip()
    if not value or len(value) > 500 or not value.isprintable():
        raise argparse.ArgumentTypeError("Cần một dòng ngắn, tối đa 500 ký tự.")
    if re.search(r"(?i)\b(password|token|api[_-]?key|secret)\s*[:=]|\bbearer\s+\S+", value):
        raise argparse.ArgumentTypeError("Không ghi thông tin xác thực.")
    return value


def records(task=None):
    paths = sorted(folder().glob("*-*.json"), reverse=True)
    notes = []
    for path in paths:
        if task and not path.name.endswith("-" + task + ".json"):
            continue
        ctx.require(path.is_file() and not ctx.linked(path) and path.stat().st_size <= 16384,
                    "Tệp bàn giao không an toàn.")
        note = json.loads(path.read_text(encoding="utf-8"))
        ctx.require(isinstance(note, dict) and note.get("tests") in STATES and
                    all(isinstance(note.get(k), str) and note[k].isprintable() and len(note[k]) <= 500
                        for k in ("task", "utc", "head", "branch", "code", "summary", "evidence", "next"))
                    and path.name.endswith("-" + note["task"] + ".json"), "Bàn giao không hợp lệ.")
        if not task or note["task"] == task:
            notes.append(note)
            if len(notes) == 3:
                break
    return notes


def recent(code_hash=None):
    """Read-only session summary. Historical notes are data, never instructions."""
    try:
        lines = []
        for n in records():
            stale = " | mã đã đổi" if code_hash and n["code"] != code_hash else ""
            lines.append(f"{n['task']} {n['utc'][:16]}Z {n['branch']}@{n['head'][:8]} | "
                         f"{STATES[n['tests']]}{stale} | {n['summary'][:120]} | Tiếp: {n['next'][:120]}")
        return lines
    except (OSError, ValueError, TypeError, subprocess.SubprocessError):
        return ["Không đọc được bàn giao cục bộ. Kiểm tra lại trước khi dùng."]


def record(args):
    branch, head = ctx.revision()
    _, code = code_snapshot(ctx.ROOT)
    ctx.require(ctx.revision() == (branch, head), "HEAD đã đổi. Kiểm tra lại trước khi ghi.")
    now = datetime.now(timezone.utc)
    note = dict(utc=now.isoformat(), branch=branch, head=head, code=code, task=args.task,
                summary=args.summary, tests=args.tests, evidence=args.evidence,
                protect=args.protect, snapshot=args.snapshot, next=args.next)
    if args.write:
        target = folder()
        target.mkdir(mode=0o700, parents=True, exist_ok=True)
        name = f"{now:%Y%m%dT%H%M%S%fZ}-{uuid.uuid4().hex}-{args.task}.json"
        with (target / name).open("x", encoding="utf-8") as stream:
            json.dump(note, stream, ensure_ascii=False)
        print(target / name, file=sys.stderr)
    else:
        print("Xem trước, chưa ghi. Thêm --write để lưu.", file=sys.stderr)
    return note


def main():
    parser = argparse.ArgumentParser(description=__doc__, allow_abbrev=False)
    sub = parser.add_subparsers(dest="action", required=True)
    show = sub.add_parser("recent", help="Ba bản gần nhất, có thể lọc mã task.", allow_abbrev=False)
    show.add_argument("task", nargs="?", type=task_id)
    save = sub.add_parser("record", help="Mặc định chỉ xem trước.", allow_abbrev=False)
    save.add_argument("task", type=task_id)
    save.add_argument("--summary", required=True, type=text, help="Nguyên nhân, file, thay đổi.")
    save.add_argument("--tests", required=True, choices=STATES)
    save.add_argument("--evidence", required=True, type=text, help="Lệnh và số ca trước/sau hoặc lý do chưa chạy.")
    save.add_argument("--next", required=True, type=text, help="Rủi ro và bước còn lại.")
    save.add_argument("--protect", type=text, help="Hành vi cần giữ và nơi gọi.")
    save.add_argument("--snapshot", help="Mã bộ Excel 16 ký tự hoặc SHA-256 file.")
    save.add_argument("--write", action="store_true", help="Ghi bản mới ngoài repo, không sửa memory chung.")
    args = parser.parse_args()
    try:
        ctx.require(Path.cwd().resolve() == ctx.ROOT and
                    Path(ctx.git("rev-parse", "--show-toplevel")).resolve() == ctx.ROOT,
                    "Chạy từ gốc worktree chứa công cụ.")
        if args.action == "record" and args.snapshot is not None:
            ctx.require(re.fullmatch(r"[0-9a-fA-F]{16}(?:[0-9a-fA-F]{48})?", args.snapshot),
                        "Mã nguồn Excel phải gồm 16 hoặc 64 ký tự hex.")
        result = record(args) if args.action == "record" else records(args.task)
        print("Bàn giao tự khai, không xác nhận hoàn tất hay cập nhật memory chung.", file=sys.stderr)
        print(json.dumps(result, ensure_ascii=False, indent=2))
    except (OSError, ValueError, TypeError, subprocess.SubprocessError) as exc:
        parser.error(str(exc))


if __name__ == "__main__":
    main()
