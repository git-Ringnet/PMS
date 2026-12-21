"""Build and search a directed Graphify AST index of the local PMS code."""
import hashlib
import json
import os
from pathlib import Path
import subprocess
import sys


ROOT = Path(__file__).resolve().parents[2]
OUTPUT = "graphify-out"
METADATA = "pms-graph.json"
REPORT = "GRAPH_REPORT.md"
SCHEMA = 1


def _sha(path):
    with path.open("rb") as stream:
        return hashlib.file_digest(stream, "sha256").hexdigest()


def _head(root):
    return subprocess.check_output(
        ["git", "--no-optional-locks", "rev-parse", "HEAD"], cwd=root, encoding="utf-8"
    ).strip()


def _cached(root, fingerprint, head, count):
    folder = root / OUTPUT
    try:
        data = json.loads((folder / METADATA).read_text(encoding="utf-8"))
        if (data["schema"] == SCHEMA and data["fingerprint"] == fingerprint
                and data["head"] == head and data["files"] == count
                and 0 < data["covered"] <= count and data["nodes"] > 0 and data["edges"] > 0
                and (folder / REPORT).is_file() and data["sha256"] == _sha(folder / "graph.json")):
            return data
    except (OSError, ValueError, TypeError, KeyError):
        pass
    return None


def _interpreter(root):
    # Never execute the interpreter path stored by a repo's .graphify_python.
    user = Path(os.environ.get("APPDATA", ""))
    uv = user / "uv/tools/graphifyy/Scripts/python.exe"
    python = uv if user.is_absolute() and uv.is_file() else Path(sys.executable)
    if python.resolve().is_relative_to(root):
        raise ValueError("Cần Python Graphify nằm ngoài repo.")
    return str(python)


def ensure(root: Path, paths: list[str], fingerprint: str, head: str) -> dict:
    """Reuse only a graph matching both the checked-out revision and on-disk code."""
    root = root.resolve()
    if (root / OUTPUT).resolve() != root / OUTPUT:
        raise ValueError("Không đọc graph qua liên kết.")
    cached = _cached(root, fingerprint, head, len(paths))
    if cached:
        return cached
    # The isolated worker resolves its own allowlist instead of taking paths on stdin.
    result = subprocess.run(
        [_interpreter(root), "-I", "-B", "-X", "utf8", str(Path(__file__).resolve()), "--build"],
        cwd=root, input=json.dumps([fingerprint, head]), encoding="utf-8",
        stdout=subprocess.PIPE, stderr=subprocess.PIPE,
    )
    if result.returncode:
        message = result.stderr.strip().splitlines()
        raise RuntimeError("Không dựng được Graphify. " + (message[-1] if message else "Kiểm tra Python Graphify."))
    metadata = _cached(root, fingerprint, head, len(paths))
    if not metadata:
        raise RuntimeError("Graph không khớp mã đang mở.")
    return metadata


def neighbors(root: Path, terms: list[str], limit=8) -> list[str]:
    """Rank direct edges from an ensured graph. Never infer a missing API link."""
    words = " ".join(terms).casefold().split()
    if not words or limit <= 0:
        return []
    data = json.loads((root / OUTPUT / "graph.json").read_text(encoding="utf-8"))
    nodes = {n["id"]: n for n in data["nodes"] if n.get("source_file") and not n.get("external")}

    def location(node):
        line = node.get("source_location", "")
        return f"{node['source_file']}:{line}:{node['label']}"

    def relevance(node):
        label = node["label"].casefold().removesuffix("()")
        if label in words:
            return 0
        if any(word in label for word in words):
            return 1
        return 2

    ranked = []
    for edge in data["links"]:
        src, dst = nodes.get(edge["source"]), nodes.get(edge["target"])
        if not src or not dst:
            continue
        text = f"{location(src)} [{edge['relation']} {edge.get('confidence', '?')}] → {location(dst)}"
        lower = text.casefold()
        if not all(word in lower for word in words):
            continue
        rank = (
            min(relevance(src), relevance(dst)), edge.get("confidence") != "EXTRACTED",
            edge["relation"] != "calls", src["source_file"] == dst["source_file"],
            edge["relation"] == "contains",
        )
        ranked.append((rank, text))
    return [text for _, text in sorted(ranked)[:limit]]


def _build(root, paths, fingerprint, head):
    from importlib.metadata import version
    from graphify.build import build_from_json
    from graphify.cluster import cluster
    from graphify.detect import _is_sensitive
    from graphify.export import to_json
    from graphify.extract import extract
    from graphify.paths import write_text_atomic
    from pms_sources import code_snapshot

    out = root / OUTPUT
    out.mkdir(exist_ok=True)
    if out.resolve() != out or (out / "cache").resolve() != out / "cache":
        raise ValueError("Thư mục graph không được là liên kết.")
    inputs = [root / name for name in paths if not _is_sensitive(Path(name))]
    print(f"Graphify AST | {len(inputs)} files", flush=True)
    ast = extract(inputs, root=root, cache_root=root, max_workers=4)
    print(f"AST | {len(ast['nodes'])} nodes | {len(ast['edges'])} edges", flush=True)
    graph = build_from_json(ast, directed=True, root=root)
    del ast
    if not graph.number_of_edges():
        raise ValueError("Graphify không tạo được liên kết.")
    groups = cluster(graph)
    sources = {str(node.get("source_file", "")).replace("\\", "/") for _, node in graph.nodes(data=True)}
    covered = set(paths) & sources
    if _head(root) != head or code_snapshot(root)[1] != fingerprint:
        raise ValueError("Mã nguồn hoặc HEAD thay đổi khi dựng graph, cần chạy lại.")
    target = out / "graph.json"
    to_json(graph, groups, str(target), force=True, built_at_commit=head)
    meta = {
        "schema": SCHEMA, "graphify": version("graphifyy"), "fingerprint": fingerprint,
        "head": head, "nodes": graph.number_of_nodes(), "edges": graph.number_of_edges(),
        "files": len(paths), "covered": len(covered), "skipped_sensitive": len(paths) - len(inputs),
        "communities": len(groups), "sha256": _sha(target),
    }
    lines = [
        "# Graphify PMS", "",
        f"- HEAD `{head}`, mã nguồn `{fingerprint}`.",
        f"- Graphify {meta['graphify']} phân tích AST trên máy, 0 token LLM.",
        f"- {meta['nodes']} nút, {meta['edges']} cạnh có hướng, {len(groups)} nhóm.",
        f"- {len(covered)}/{len(paths)} file có ít nhất một nút, {meta['skipped_sensitive']} file nhạy cảm đã bỏ qua.",
        "- Đối chiếu nơi gọi và quyền trong mã nguồn. AST Vue chỉ xét khối script. "
        "Một cạnh suy luận không chứng minh luồng HTTP hoặc nghiệp vụ.",
    ]
    for ext in sorted({Path(p).suffix for p in paths}):
        subset = {p for p in paths if p.endswith(ext)}
        lines.append(f"- `{ext}` có nút trong {len(covered & subset)}/{len(subset)} file.")
    write_text_atomic(out / REPORT, "\n".join(lines) + "\n")
    write_text_atomic(out / METADATA, json.dumps(meta, indent=2) + "\n")
    return meta


if __name__ == "__main__":
    if Path.cwd().resolve() != ROOT:
        sys.exit("Chạy tại gốc repo PMS.")
    sys.path.append(str(Path(__file__).resolve().parent))
    from pms_sources import code_snapshot
    os.environ.pop("GRAPHIFY_OUT", None)
    try:
        head = _head(ROOT)
        paths, fingerprint = code_snapshot(ROOT)
        if sys.argv[1:] == ["--build"]:
            if json.load(sys.stdin) != [fingerprint, head]:
                raise ValueError("Mã nguồn đã đổi trước khi dựng graph.")
            _build(ROOT, paths, fingerprint, head)
        elif len(sys.argv) == 1:
            print(json.dumps(ensure(ROOT, paths, fingerprint, head), ensure_ascii=False))
        else:
            raise ValueError("Chạy pms_graph.py không tham số.")
    except (OSError, ImportError, ValueError, RuntimeError, subprocess.CalledProcessError) as exc:
        sys.exit(f"STOP: {exc}")
