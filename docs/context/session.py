"""Open a read-only local PMS session. No cache rebuild, external services, or test runs."""
import argparse
import json
import os
from pathlib import Path
import re
import subprocess
import sys

HERE = Path(__file__).resolve().parent
sys.path.insert(0, str(HERE))  # Python -I does not add the script directory.
import context as ctx
import pms_graph
import pms_lookup as lookup
import pms_map
from pms_sources import code_snapshot


ROOT = ctx.ROOT
OUT = ROOT / "graphify-out"


def verified_graph(paths, code_hash, head, terms):
    """Never rebuild implicitly. Look at only current, non-link local graph files."""
    names = (pms_graph.METADATA, pms_graph.REPORT, "graph.json")
    if ctx.linked(OUT) or any(ctx.linked(OUT / name) for name in names):
        return ["Graphify bị chặn: đường dẫn không an toàn."], []
    meta = pms_graph._cached(ROOT, code_hash, head, len(paths))
    if not meta:
        return ["Graphify chưa có hoặc cũ; không dùng. Tra code trực tiếp, chỉ dựng lại khi được duyệt."], []
    graph = [f"Graphify {meta['covered']}/{meta['files']} file có nút | {meta['nodes']} nút | "
             f"{meta['edges']} cạnh | graphify-out/GRAPH_REPORT.md",
             "Cạnh EXTRACTED vẫn phải kiểm tại mã. Graph Vue không thay việc đọc template."]
    edges = []
    # Each symbol is a separate alternative, not a requirement that all aliases appear in one edge.
    focus = sorted(terms, key=lambda s: (s in lookup.TOPICS, -len(s)))[:4]
    for word in focus:
        for edge in pms_graph.neighbors(ROOT, [word], limit=3):
            if edge not in edges:
                edges.append(edge)
        if len(edges) >= 6:
            break
    return graph, edges[:8]


def read_source(args):
    """Keep the XLSX result in this process only. Do not guess a newer export."""
    if args.task == ctx.TASK:
        ctx.require(not any((args.file, args.sheet, args.row, args.header, args.sha256)),
                    "Không thay file hoặc ô trên thẻ đã ghim. Dùng truy vấn tự do cho bản mới.")
        source = args.sources or os.getenv("PMS_CONTEXT_SOURCES")
        if not source:
            card_path = HERE / "tasks" / (ctx.TASK + ".md")
            ctx.require(card_path.is_file() and not ctx.linked(card_path), "Thiếu thẻ task.")
            card = card_path.read_text(encoding="utf-8-sig")
            pin = re.search(r"Snapshot: \x60([0-9a-f]{16})\x60", card)
            ctx.require(pin, "Thiếu mã bộ nguồn.")
            source = Path.home() / "PMS-Worktrees/PMS-ContextLocal/sources" / pin[1]
        lines = ctx.pinned_task(["--sources", str(source), "--read"])
        return json.loads(lines[-1]), [lines[0], "docs/context/tasks/FO-CHK-BULK.md"]
    ctx.require(not args.sources, "--sources chỉ dùng với FO-CHK-BULK.")
    if not any(x is not None for x in (args.file, args.sheet, args.row, args.header, args.sha256)):
        return None, []
    ctx.require(args.file and args.sheet and args.row and args.header,
                "Cần --file, --sheet, --row và --header cho bản xuất chưa ghim.")
    reader = ROOT / "docs/tools/excel_row_reader.py"
    ctx.require(reader.is_file() and not ctx.linked(reader), "Thiếu công cụ đọc Excel đáng tin cậy.")
    ctx.require(not ctx.linked(Path(args.file).absolute()), "Không đọc Excel qua liên kết.")
    cmd = [sys.executable, "-I", "-B", "-X", "utf8", reader,
           str(args.row), "--file", args.file, "--sheet", args.sheet,
           "--header", str(args.header), "--json"]
    if args.sha256:
        cmd += ["--sha256", args.sha256]
    result = subprocess.run(cmd, cwd=ROOT, stdout=subprocess.PIPE, stderr=subprocess.PIPE, encoding="utf-8", timeout=30)
    ctx.require(not result.returncode, "Không đọc được bản xuất đã chỉ định.")
    return json.loads(result.stdout), ["Bản xuất chỉ định trực tiếp, chưa ghim theo task. Đối chiếu phiên bản và ảnh."]


def api_candidates(mapping, terms):
    """Prefer endpoint, handler or HTTP-client matches, not a permission token alone."""
    keys = [lookup.compact(t) for t in terms if len(lookup.compact(t)) >= 4]
    matches = []
    unique = set()
    for route in mapping["routes"]:
        refs = [route["url"], route["controller"], route["action"]]
        refs += [mapping["services"][i]["name"] or "" for i in route["services"]]
        if not any(key in lookup.compact(ref) for ref in refs for key in keys):
            continue
        endpoint = (route["method"], route["url"], route["at"])
        if endpoint not in unique:
            unique.add(endpoint)
            matches.append(route)
    if not matches:
        return pms_map.lookup(mapping, terms, limit=10), "khớp rộng, có thể chỉ do quyền hoặc caller"
    lines = pms_map.lookup({**mapping, "routes": matches}, terms, limit=14)
    return list(dict.fromkeys(lines)), "khớp endpoint/handler/HTTP client; chưa xác nhận luồng chạy"


def session(args):
    ctx.require(Path.cwd().resolve() == ROOT and Path(ctx.git("rev-parse", "--show-toplevel")).resolve() == ROOT,
                "Chạy từ gốc worktree chứa session.py.")
    ctx.require(not (ROOT / "AGENTS.override.md").exists(), "Có AGENTS.override.md. Cần rà lại quy tắc.")
    branch, head = ctx.revision()
    query = (args.task or "").strip()
    ctx.require(args.task is None or query, "Task trống. Bỏ đối số để xem tổng quan, hoặc cung cấp tên task.")
    ctx.require(len(query) <= 240 and all(c.isprintable() for c in query), "Task quá dài hoặc có ký tự điều khiển.")
    if query.upper() == ctx.TASK:
        query = args.task = ctx.TASK
    elif re.fullmatch(r"FO-[A-Z0-9]+(?:-[A-Z0-9]+)+", query, re.I):
        raise ValueError("Không có thẻ task này. Nhập tên chức năng hoặc mã task đã xác minh.")
    ctx.require(not lookup.ambiguous(query), "Có nhiều chức năng thay thế nhau. Chọn một task hoặc chỉ định route/file.")
    row, source = read_source(args)
    if row:
        source += [f"{row['sheet']} | dòng {row['row']} | tiêu đề {row['header']} | SHA-256 {row['sha256']}",
                   "Ô " + ", ".join(c["address"] for c in row["cells"]) +
                   " | ảnh nhúng neo theo dòng: " + str(len(row["images"]))] + row["warnings"]
        if args.show_row:
            source.append(json.dumps(row, ensure_ascii=False))
    else:
        source = ["Chưa ghim Excel cho yêu cầu này; không tìm/đoán file mới nhất. Chỉ đọc nghiệp vụ từ nguồn đã xác minh."]
    ctx.require(row or not args.show_row, "--show-row cần nguồn Excel.")
    terms = lookup.keywords(query)
    tracked = set(ctx.git("ls-tree", "-r", "--name-only", "-z", head).split("\0")) - {""}
    docs = {p for p in tracked if p.endswith(".md") and ctx.allowed(p)} | set(ctx.local_docs(tracked))
    paths, code_hash = code_snapshot(ROOT)
    mapping = pms_map.build(ROOT, paths) if terms else None
    history = lookup.history() if terms else []
    try:
        graph, edges = verified_graph(paths, code_hash, head, terms)
    except (OSError, ValueError, TypeError, RuntimeError, AttributeError, KeyError, ImportError):
        graph, edges = ["Graphify không đọc được. Không dùng graph cũ; kiểm mã trực tiếp."], []
    changes = ctx.git("status", "--short", "--untracked-files=normal").splitlines()
    missing = [p for p in ctx.GUIDES if not (ROOT / p).is_file() or ctx.linked(ROOT / p)]
    pages = sorted({p.split("/")[3] for p in paths if p.startswith("frontend/src/pages/") and p.count("/") > 3})
    blocks = {
        "PMS · chỉ đọc": [f"{branch} @ {head}", f"{len(tracked)} đường dẫn HEAD | {len(paths)} file code hiện tại | "
                         f"SHA-256 {code_hash[:16]} | {len(changes)} mục Git thay đổi",
                         "Module Vue: " + ", ".join(pages), *graph,
                         "Không bao gồm workbook ngoài repo, thay đổi worktree khác và tài liệu ignored chưa có.",
                         "Xem git status --short --branch, git diff và git diff --cached trước khi sửa."],
        "Thiếu tài liệu": missing,
        "Excel": source,
        "Skill đề xuất theo phạm vi, đọc SKILL.md trước khi áp dụng": lookup.skills(ROOT, terms, query, bool(row)),
    }
    if terms:
        static, scope = api_candidates(mapping, terms)
        tests = lookup.tests_for(ROOT, paths, terms)
        refs = lookup.references(ROOT, sorted(docs), terms)
        if "checkout" in terms:
            specific_test = "docs/context/tests/checkout-bulk.test.mjs"
            if (ROOT / specific_test).is_file() and not ctx.linked(ROOT / specific_test):
                tests = [specific_test, *tests]
            card = f"docs/context/tasks/{ctx.TASK}.md"
            if (ROOT / card).is_file() and not ctx.linked(ROOT / card):
                refs += [card]
        commits = lookup.commits(history, terms, tests, limit=4)
        blocks.update({
            "Tra cứu": [", ".join(terms)],
            "API và dữ liệu · ứng viên tĩnh, kiểm tại nơi gọi": [scope, *static] if static else ["Chưa tìm thấy liên kết tĩnh."],
            "Graphify · cạnh ứng viên": edges or ["Chưa có cạnh phù hợp đã xác minh phiên bản; tra mã."],
            "Tài liệu và lịch sử nghiệp vụ cần đọc": refs or ["Chưa tìm thấy tài liệu khớp."],
            "Test ứng viên · chưa chạy, không xác nhận bao phủ": tests or ["Chưa tìm thấy test phù hợp."],
            "Commit liên quan · đối chiếu diff": commits or ["Chưa có commit khớp trong lịch sử đã xét."],
        })
        blocks["PMS · chỉ đọc"] += pms_map.summary(mapping)
        if not any((static, tests, refs, edges, commits)):
            blocks["Phạm vi chưa rõ"] = ["Không có nguồn khớp. Cần tên màn hình, route, file hoặc hành vi mong đợi."]
    else:
        blocks["Phạm vi chưa rõ"] = [
            "Chưa chọn task. Không suy ra nhiệm vụ từ hàng Excel hoặc dữ liệu cũ. Hỏi tên màn hình, hành vi hoặc route."
        ]
    blocks["Hồi quy · chưa chạy"] = [
        "Đọc docs/context/REGRESSION.md; chốt hành vi phải giữ, nơi gọi, test tái hiện, môi trường cô lập và người tích hợp."
    ]
    if "checkout" in terms and (ROOT / "docs/context/regression.py").is_file():
        blocks["Hồi quy · chưa chạy"] += [
            "Chỉ chạy sau khi duyệt phạm vi: python -I -B -X utf8 docs/context/regression.py FO-CHK-BULK"]
    handoff_path = HERE / "pms_handoff.py"
    if handoff_path.is_file() and not ctx.linked(handoff_path):
        import pms_handoff
        try:
            blocks["Bàn giao cục bộ · tự khai, cần đối chiếu lại"] = pms_handoff.recent(code_hash=code_hash)
        except (OSError, ValueError, RuntimeError):
            blocks["Bàn giao cục bộ · tự khai, cần đối chiếu lại"] = ["Không đọc được ghi chú cục bộ."]
    blocks["Quy trình"] = [
        "Đọc AGENTS.md, .agents/AGENTS.md và docs/context/START.md. Đọc đúng tài liệu tab và mục lịch sử được dẫn; không quét cả log.",
        "Đối chiếu legacy và truy nơi gọi bằng git grep; với file mới, tra đúng phạm vi bằng công cụ tìm văn bản cục bộ.",
        "Không sửa file chung khi chưa duyệt. Lấy mốc → tái hiện → sửa → kiểm bản tích hợp. Ghi Đạt / Lỗi / Chưa chạy / Bị chặn.",
    ]
    ctx.require(ctx.revision() == (branch, head) and code_snapshot(ROOT)[1] == code_hash,
                "HEAD hoặc mã nguồn đã đổi trong lúc đọc; chạy lại.")
    return {key: value for key, value in blocks.items() if value}


def main():
    parser = argparse.ArgumentParser(description=__doc__, allow_abbrev=False)
    parser.add_argument("task", nargs="?", help="FO-CHK-BULK hoặc từ khóa nghiệp vụ/kỹ thuật")
    for key in ("sources", "file", "sheet", "sha256"):
        parser.add_argument("--" + key)
    parser.add_argument("--row", type=int)
    parser.add_argument("--header", type=int)
    parser.add_argument("--show-row", action="store_true", help="Hiện nội dung ô Excel trong terminal")
    parser.add_argument("--json", action="store_true")
    args = parser.parse_args()
    try:
        blocks = session(args)
    except (ValueError, OSError, subprocess.SubprocessError, KeyError, TypeError) as exc:
        parser.error(str(exc) if isinstance(exc, ValueError) else "Chưa lấy được context. Kiểm tra quyền đọc, nguồn và trạng thái Git.")
    if args.json:
        print(json.dumps(blocks, ensure_ascii=False))
    else:
        for title, lines in blocks.items():
            print(f"\n[{title}]")
            for line in lines:
                print("- " + ctx.clean(line))


if __name__ == "__main__":
    sys.stdout.reconfigure(encoding="utf-8")
    main()
