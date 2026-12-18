"""Local, opt-in regression gate; never runs the app, PHP, or database commands."""
import argparse
import hashlib
import json
import os
from pathlib import Path
import subprocess
import sys


ROOT = Path(__file__).resolve().parents[2]
TASK = "FO-CHK-BULK"
TESTS = (
    "frontend/tests/checkout-status.test.js",
    "frontend/tests/checkout-single-guest-547.test.js",
    "frontend/tests/checkout-realtime-tabs.test.js",
    "docs/context/tests/checkout-bulk.test.mjs",
)
PMS_CONTEXT_TESTS = ROOT / "docs/context/tests/test_context.py"


class Blocked(Exception):
    pass


def clean_env():
    return {k: os.environ[k] for k in ("PATH", "SystemRoot", "WINDIR", "TEMP", "TMP", "TMPDIR")
            if k in os.environ}


def run(args, cwd=ROOT, timeout=120):
    return subprocess.run(args, cwd=cwd, env=clean_env(), stdout=subprocess.PIPE,
                          stderr=subprocess.STDOUT, timeout=timeout, check=False)


def git(*args):
    result = run(["git", "--no-optional-locks", "-c", "core.fsmonitor=false", *args])
    if result.returncode:
        raise Blocked(f"Lệnh Git không thành công: {args[0]}")
    return result.stdout


def split_paths(output):
    return {p for p in output.decode("utf-8").split("\0") if p}


def snapshot(root, base_ref):
    if Path(git("rev-parse", "--show-toplevel").decode("utf-8").strip()).resolve() != root:
        raise Blocked("Sai thư mục gốc Git.")
    head = git("rev-parse", "HEAD").decode("ascii").strip()
    base = git("rev-parse", "--verify", "--end-of-options", f"{base_ref}^{{commit}}").decode("ascii").strip()
    if git("ls-files", "--unmerged"):
        raise Blocked("Còn xung đột Git.")
    flags = ("--no-renames", "--no-ext-diff", "--no-textconv", "--name-only", "-z")
    changed = split_paths(git("diff", *flags, base, "--"))
    staged = split_paths(git("diff", "--cached", *flags, "--"))
    unstaged = split_paths(git("diff", *flags, "--"))
    stray = split_paths(git("ls-files", "--others", "--exclude-standard", "-z"))
    paths = sorted(changed | staged | unstaged | stray)
    digest = hashlib.sha256(f"{base}\n{head}\n".encode())
    # Distinguish index content from the worktree, even if changes cancel out.
    digest.update(git("diff", "--cached", "--binary", "--no-renames",
                      "--no-ext-diff", "--no-textconv", "--"))
    for name in paths:
        path = root / name
        if not path.is_relative_to(root) or path.resolve() != path or path.is_symlink():
            raise Blocked(f"Không kiểm nội dung qua liên kết: {name}")
        if any(part.casefold().startswith(".env") for part in path.relative_to(root).parts) or path.suffix.lower() in {
            ".xls", ".xlsx", ".xlsm", ".db", ".sqlite", ".sqlite3",
        }:
            raise Blocked(f"Đưa cấu hình/dữ liệu này ra ngoài bản thay đổi trước khi chạy: {name}")
        digest.update(name.encode("utf-8") + b"\0")
        if not path.exists():
            digest.update(b"deleted\0")
            continue
        if not path.is_file() or path.stat().st_size > 32 * 1024 * 1024:
            raise Blocked(f"Không thể kiểm tệp đặc biệt hoặc trên 32 MiB: {name}")
        with path.open("rb") as source:
            digest.update(hashlib.file_digest(source, "sha256").digest())
    return base, head, paths, digest.hexdigest(), staged, unstaged, stray


def scopes(paths):
    required, checkout = set(), False
    for name in (p.casefold() for p in paths):
        filename = name.rsplit("/", 1)[-1]
        checkout |= (
            "checkout" in filename or name == "docs/context/regression.py"
            or name.startswith(("backend/routes/", "backend/app/models/", "backend/config/"))
            or name in {"backend/app/http/controllers/api/guestcontroller.php",
                        "frontend/src/services/booking-service.js",
                        "frontend/src/services/http.js"}
        ) and not name.endswith(".md")
        if name.endswith(".md"):
            continue
        if name.startswith("frontend/"):
            required.update(("frontend", "frontend-build"))
        elif name.startswith("backend/"):
            required.add("backend")
        elif name.startswith(("docs/context/", "docs/tools/")):
            continue
        else:
            required.add("integration")
        if name.startswith(("backend/database/", "backend/routes/", "backend/config/",
                            "backend/app/http/middleware/", "backend/app/models/",
                            "frontend/src/services/", "frontend/src/router/", "old_database_struct/")):
            required.add("integration")
    return sorted(required), checkout


def evidence(path, key, required, root):
    if not path:
        return set(required)
    path = path.resolve()
    if path.is_relative_to(root):
        raise Blocked("Để tệp bằng chứng ngoài worktree, tránh thay đổi fingerprint.")
    if not path.is_file() or path.stat().st_size > 64 * 1024:
        raise Blocked("Không đọc được bằng chứng JSON (tối đa 64 KiB).")
    record = json.loads(path.read_text(encoding="utf-8-sig"))
    if not isinstance(record, dict) or record.get("fingerprint") != key:
        raise Blocked("Bằng chứng không khớp fingerprint hiện tại.")
    entries = record.get("checks")
    if not isinstance(entries, dict):
        raise Blocked("Thiếu đối tượng checks trong bằng chứng.")
    missing = set(required)
    for name in required:
        item = entries.get(name)
        if (isinstance(item, dict) and item.get("result") == "passed"
                and isinstance(item.get("command"), str) and item["command"].strip()
                and type(item.get("checks")) is int and item["checks"] > 0):
            missing.discard(name)
    return missing


def diff_checks(base):
    for args in [("diff", "--check", "--no-ext-diff", "--no-textconv", base, "--"),
                 ("diff", "--cached", "--check", "--no-ext-diff", "--no-textconv", "--")]:
        result = run(["git", "--no-optional-locks", *args])
        if result.returncode:
            print(result.stdout.decode("utf-8", errors="replace").strip())
            return False
    print("ĐẠT | git diff --check (bản làm việc + index)")
    return True


def context_tests():
    if not PMS_CONTEXT_TESTS.is_file():
        raise Blocked("Thiếu test_context.py.")
    # Run only tests that do not depend on a specific workbook or external services.
    cases = ["ContextTest." + name for name in (
        "test_project_matches_current_checkout", "test_find_includes_frontend_tests",
        "test_local_checkout_doc_once", "test_wrong_working_directory",
        "test_missing_or_invalid_inputs", "test_bad_manifest_and_fake_files",
    )]
    result = run([sys.executable, "-I", "-B", "-X", "utf8", str(PMS_CONTEXT_TESTS), *cases])
    print(result.stdout.decode("utf-8", errors="replace").strip(), flush=True)
    return result.returncode == 0


def checkout_tests():
    if not all((ROOT / file).is_file() and (ROOT / file).resolve() == ROOT / file for file in TESTS):
        raise Blocked("Thiếu hoặc có liên kết trong test Checkout.")
    # Do not let successful static tests mask a missing behavioral suite.
    okay = True
    for files, minimum in ((TESTS[:-1], 1), (TESTS[-1:], 3)):
        result = run(["node", "--test", "--test-reporter=tap", *files])
        output = result.stdout.decode("utf-8", errors="replace")
        lines = output.splitlines()
        passed = next((line.split()[-1] for line in lines if line.startswith("# pass ")), "0")
        valid = (result.returncode == 0 and int(passed) >= minimum
                 and "# skipped 0" in lines and "# todo 0" in lines)
        print("\n".join(lines[-8:]) if valid else output.strip(), flush=True)
        okay &= valid
    return okay


def main():
    parser = argparse.ArgumentParser(description="Kiểm trước merge ở worktree hiện tại; không chạy PHP/DB.")
    parser.add_argument("--base", default="HEAD", help="Mốc đã duyệt, mặc định HEAD")
    parser.add_argument("--run", action="store_true", help="Chạy các kiểm tra cục bộ; mặc định chỉ lập danh sách")
    parser.add_argument("--evidence", type=Path, help="Bằng chứng JSON tự khai, nằm ngoài worktree")
    args = parser.parse_args()
    if Path.cwd().resolve() != ROOT:
        raise Blocked("Chạy từ thư mục gốc PMS chứa script này.")
    initial = snapshot(ROOT, args.base)
    base, head, paths, key, staged, unstaged, stray = initial
    required, checkout = scopes(paths)
    print(f"HEAD {head}\nBASE {base}\nFINGERPRINT {key}")
    for path in paths:
        print(f"  {path}")
    print("CẦN BẰNG CHỨNG RIÊNG | " + (", ".join(required) or "không có thay đổi app nhận diện"))
    if unstaged or stray:
        print("Chỉ kiểm bản làm việc, KHÔNG xác nhận commit đang stage. Kiểm lại sau khi tích hợp.")
    print("SKIP | PHP/DB, build, UI thật và test ngoài phạm vi. Không phải CI.")
    if not args.run or not paths:
        print("CHƯA XÁC NHẬN | " + ("chỉ xem kế hoạch" if not args.run else "không thấy thay đổi"))
        return 2

    checks = [("Git", lambda: diff_checks(base)), ("Context", context_tests)]
    if checkout:
        checks.append(("Checkout FE", checkout_tests))
    else:
        print("SKIP | Checkout FE không thuộc phạm vi nhận diện.")
    if staged & unstaged:
        raise Blocked("Có file cùng lúc đổi trong index và worktree. Rà lại hai bản trước khi xác nhận.")
    failed = False
    for name, check in checks:
        passed = check()
        print(f"{'ĐẠT' if passed else 'LỖI'} | {name}", flush=True)
        failed |= not passed
    if failed:
        return 1

    missing = evidence(args.evidence, key, required, ROOT)
    if snapshot(ROOT, args.base) != initial:
        raise Blocked("Worktree/mốc đã đổi trong lúc kiểm. Chạy lại trên bản tích hợp.")
    if missing:
        print("BỊ CHẶN | Chưa xác nhận: " + ", ".join(sorted(missing)))
        return 2
    print("ĐẠT | Kiểm tra cục bộ trên fingerprint này, không thay thế review.")
    if required:
        print("Các kiểm tra ngoài wrapper là bằng chứng do người chạy tự khai.")
    return 0


if __name__ == "__main__":
    sys.stdout.reconfigure(encoding="utf-8")
    try:
        sys.exit(main())
    except (Blocked, subprocess.TimeoutExpired, OSError, ValueError) as exc:
        print(f"BỊ CHẶN | {exc}")
        sys.exit(2)
