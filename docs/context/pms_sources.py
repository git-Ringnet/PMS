"""Input boundary for the local PMS code index. Use disk contents, including Git changes."""
from hashlib import sha256
from pathlib import Path
import subprocess


CODE_ROOTS = (
    "frontend/src", "frontend/tests", "frontend/scripts", "backend/app", "backend/routes",
    "backend/tests", "backend/database/migrations", "backend/database/seeders",
    "backend/database/factories", "backend/database/report_templates", "backend/resources",
    "backend/bootstrap", "backend/config", "backend/scripts",
)
CODE_EXTENSIONS = {".vue", ".js", ".mjs", ".ts", ".php"}


def regular(root: Path, name: str, seen: dict) -> bool:
    """Skip links, including junctions in a parent directory."""
    path = root / name
    if path.parent not in seen:
        seen[path.parent] = (path.parent.resolve() == path.parent
                             and path.parent.is_relative_to(root))
    return seen[path.parent] and not path.is_symlink() and path.is_file()


def fingerprint(root, paths, extra=""):
    digest = sha256(extra.encode())
    for name in sorted(paths):
        digest.update(name.encode("utf-8") + b"\0")
        digest.update(sha256((root / name).read_bytes()).digest())
    return digest.hexdigest()


def code_snapshot(root: Path):
    root = root.resolve()
    listing = subprocess.check_output(
        ["git", "--no-optional-locks", "ls-files", "-z", "--cached", "--others",
         "--exclude-standard", "--", *CODE_ROOTS], cwd=root,
    ).decode("utf-8")
    paths, seen = [], {}
    for name in sorted(set(listing.split("\0"))):
        path = Path(name)
        if path.suffix.lower() not in CODE_EXTENSIONS:
            continue
        if any(p.startswith(".") or p.lower() in {"vendor", "node_modules", "cache", "storage"}
               for p in path.parts):
            continue
        if regular(root, name, seen):
            paths.append(name)
    if not paths:
        raise ValueError("Không tìm thấy mã PMS trong worktree.")
    return paths, fingerprint(root, paths)
