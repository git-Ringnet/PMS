"""Static PMS evidence. Store references and identifiers only, never source bodies."""

from collections import defaultdict
from pathlib import Path
import re
import unicodedata


MAPPING = ".codex/docs/database_mapping/tables"
LEGACY = "old_database_struct/db_schema/ProVistaDTXHotel/tables"
RESOURCE = {"GET": ("index", "show"), "POST": ("store",), "PUT": ("update",),
            "PATCH": ("update",), "DELETE": ("destroy",)}


def read(root, path):
    source = root / path
    if source.is_file() and source.resolve().is_relative_to(root) and not source.is_symlink():
        return source.read_text(encoding="utf-8-sig", errors="replace")
    return ""


def ref(path, text, match):
    return f"{path}:{1 + text.count(chr(10), 0, match.start())}"


def strip_comments(text):
    # Keep line numbers and quoted URLs intact.
    def replace(m):
        token = m[0]
        return "\n" * token.count("\n") if token.startswith("/") else token
    return re.sub(r"""'(?:\\.|[^'\\\n])*'|"(?:\\.|[^"\\\n])*"|//[^\n]*|/\*.*?\*/""",
                  replace, text, flags=re.S)


def uri(value):
    return "/" + value.split("?")[0].strip("/")


def key(method, path):
    # JS template expressions, Laravel parameters and test IDs use different names.
    path = re.sub(r"\$?\{[^{}]+\}", "{}", path)
    return method.upper(), uri(path)


def permissions(statement):
    if "middleware(" not in statement:
        return []
    middleware = statement.split("middleware(", 1)[1].split("->", 1)[0]
    names = re.findall(r"""['"]([a-zA-Z0-9_.,:|*\-]+)['"]""", middleware)
    if "$canWrite" in middleware:
        names = ["$canWrite(" + ",".join(names) + ")"]
    return names + re.findall(r"(\w+)::class", middleware)


def parse_routes(path, text):
    """Recognize the route declarations in routes/api.php, including nested prefixes."""
    text = strip_comments(text)
    groups = []
    event = r"^[ \t]*(Route::\w+\s*\(.*?(?:->group\s*\(\s*function\s*\([^)]*\)\s*\{|;)|\}\s*\);)"
    for m in re.finditer(event, text, re.M | re.S):
        stmt = m[1]
        indent = m.start(1) - m.start()
        if stmt.startswith("}"):
            if groups and groups[-1][0] == indent:
                groups.pop()
            continue
        if "->group(" in stmt:
            prefix = re.search(r"""prefix\(['"]([^'"]+)""", stmt)
            groups.append((indent, prefix[1].strip("/") if prefix else "", permissions(stmt)))
            continue
        route = re.match(r"""Route::(\w+)\(\s*(?:\[([^\]]+)\],\s*)?['"]([^'"]*)['"]""", stmt)
        if not route:
            continue
        op, verbs, partial = route.groups()
        url = uri("/".join([p for _, p, _ in groups if p] + [partial.strip("/")]))
        access = [a for _, _, names in groups for a in names] + permissions(stmt)
        target = re.search(r"""(\w+)::class(?:,\s*['"](\w+)['"])?""", stmt.split("->middleware")[0])
        controller, action = target.groups() if target else ("", "")
        entry = dict(at=ref(path, text, m), controller=controller, access=access)
        if op == "apiResource":
            only = re.search(r"->only\(([^)]+)", stmt)
            skip = re.search(r"->except\(([^)]+)", stmt)
            for method, actions in RESOURCE.items():
                for name in actions:
                    if (only and name not in only[1]) or (skip and name in skip[1]):
                        continue
                    endpoint = url if name in ("index", "store") else url + "/{id}"
                    yield dict(entry, method=method, url=endpoint, action=name)
        else:
            for method in re.findall(r"\w+", verbs or op):
                yield dict(entry, method=method.upper(), url=url, action=action or "")


def parse_frontend(files):
    calls = defaultdict(list)
    services = []
    service_modules = {Path(p).stem for p in files if p.startswith("frontend/src/services/")}
    for path, text in files.items():
        if not path.startswith("frontend/src/"):
            continue
        for m in re.finditer(r"""import\s*\{([^}]+)\}\s*from\s*['"]([^'"]+)['"]""", text):
            module = Path(m[2]).stem
            for item in m[1].split(","):
                alias = re.split(r"\s+as\s+", item.strip())
                if not re.fullmatch(r"\w+", alias[0]):
                    continue
                if module not in service_modules:
                    continue
                for call in re.finditer(r"\b" + re.escape(alias[-1]) + r"(?:\.(\w+))?\s*\(", text):
                    name = alias[0] + ("." + call[1] if call[1] else "")
                    calls[module, name].append(ref(path, text, call))
        if "http." not in text:
            continue
        current = name = ""
        pattern = (r"""^export\s+(?:const|(?:async\s+)?function)\s+(\w+)|^  async (\w+)\("""
                   r"""|\bhttp\.(get|put|post|delete|patch)\s*\(\s*(['"\x60])([^'"\x60\n]+)\4""")
        for m in re.finditer(pattern, text, re.M):
            if m[1]:
                current = name = m[1]
            elif m[2]:
                name = current + "." + m[2]
            else:
                endpoint = key(m[3], m[5])
                if not re.fullmatch(r"/[\w./{}-]*", endpoint[1]):
                    continue
                services.append(dict(at=ref(path, text, m), name=name if "/services/" in path else "",
                                     method=endpoint[0], url=endpoint[1]))
    for service in services:
        module = Path(service["at"].rsplit(":", 1)[0]).stem
        service["calls"] = calls[module, service["name"]]
    return services


def model_table(model, text, tables):
    literal = re.search(r"""\$table\s*=\s*['"](\w+)['"]""", text)
    if literal:
        return literal[1], "table"
    snake = re.sub(r"(?<!^)(?=[A-Z])", "_", model).lower()
    plural = re.sub(r"([^aeiou])y$", r"\1ie", snake) + ("es" if snake.endswith(("s", "ch", "sh", "x")) else "s")
    # Only show convention-based candidates with independent schema evidence.
    return (plural, "quy ước?") if plural in tables else ("", "")


def parse_controller(path, text, models):
    methods = {}
    functions = list(re.finditer(r"\bfunction\s+(\w+)\s*\(", text))
    for i, match in enumerate(functions):
        end = functions[i+1].start() if i+1 < len(functions) else len(text)
        body = text[match.start():end]
        refs = re.findall(r"\b([A-Z]\w+)\s*(?:::|\s+\$\w+\b)", body)
        tables = re.findall(r"""\bDB::table\(\s*['"](\w+)['"]""", body)
        methods[match[1]] = dict(at=ref(path, text, match),
                                 models=list(dict.fromkeys(k for k in refs if k in models)),
                                 tables=list(dict.fromkeys(tables)))
    return methods


def add_mapping(root, table, data):
    path = f"{MAPPING}/{table}.md"
    doc = read(root, path)
    if not doc:
        return
    status = re.search(r"^- Trạng thái: \x60(Đã xác minh|Chưa xác minh|Một phần|Không import)\x60", doc, re.M)
    legacy = re.search(r"^- Legacy: \x60(\w+)\x60\s*$", doc, re.M)
    data["mapping"] = ref(path, doc, legacy) if legacy else f"{path}:1"
    data["status"] = status[1] if status else "Chưa xác minh"
    if legacy and data["status"] == "Đã xác minh":
        schema = f"{LEGACY}/{legacy[1]}.md"
        if (root / schema).is_file():
            data["legacy"] = schema + ":1"


def build(root: Path, paths: list[str]) -> dict:
    root = root.resolve()
    files, routes, models, tables, controllers = {}, [], {}, {}, {}
    tests = defaultdict(dict)
    for path in sorted(set(paths)):
        if not path.endswith((".php", ".vue", ".js", ".ts", ".mjs")):
            continue
        if path == "backend/routes/api.php":
            routes.extend(parse_routes(path, read(root, path)))
        elif path.startswith("backend/tests/"):
            text = read(root, path)
            for m in re.finditer(r"""->(get|post|put|patch|delete)(?:Json)?\(\s*['"]/api/([^'"\n?]+)""", text):
                url = re.sub(r"(^|/)(\d+|\$\w+)(?=/|$)", r"\1{}", m[2])
                tests[key(m[1], url)].setdefault(path, ref(path, text, m))
        elif path.startswith("backend/database/migrations/"):
            text = read(root, path)
            for m in re.finditer(r"""\bSchema::create\(\s*['"](\w+)['"]""", text):
                tables.setdefault(m[1], dict(at=ref(path, text, m)))
        elif path.startswith(("backend/app/Models/", "backend/app/Http/Controllers/", "frontend/src/")):
            files[path] = strip_comments(read(root, path))
    for path, text in files.items():
        if path.startswith("backend/app/Models/"):
            cls = re.search(r"\bclass\s+(\w+)", text)
            if cls:
                table, reason = model_table(cls[1], text, tables)
                models[cls[1]] = dict(at=ref(path, text, cls), table=table, reason=reason)
                if table:
                    tables.setdefault(table, {})
    for path, text in files.items():
        if path.startswith("backend/app/Http/Controllers/"):
            controllers[Path(path).stem] = parse_controller(path, text, models)
    for name, data in tables.items():
        add_mapping(root, name, data)
    services = parse_frontend(files)
    links = defaultdict(list)
    for n, service in enumerate(services):
        links[service["method"], service["url"]].append(n)
    for route in routes:
        target = controllers.get(route["controller"], {}).get(route["action"])
        route["handler"] = target
        endpoint = key(route["method"], route["url"])
        route["services"] = links[endpoint]
        route["tests"] = list(tests[endpoint].values())
    return dict(routes=routes, services=services, models=models, tables=tables)


def summary(index) -> list[str]:
    routes, services = index["routes"], index["services"]
    linked = len({n for r in routes for n in r["services"]})
    handlers = sum(bool(r["handler"]) for r in routes)
    docs = sum("mapping" in d for d in index["tables"].values())
    return [
        f"{linked}/{len(services)} lời gọi http.* có route khớp. {handlers}/{len(routes)} khai báo HTTP có phương thức controller.",
        f"{len(index['models'])} model, {len(index['tables'])} bảng, {docs} tài liệu mapping.",
        "Tra tĩnh theo tên và đường dẫn. Kiểm tra lại URL động, quyền, service gọi gián tiếp và bảng theo quy ước.",
    ]


def fold(value):
    normalized = unicodedata.normalize("NFKD", value.lower().replace("đ", "d"))
    return re.sub(r"[^a-z0-9]+", "", normalized)


def table_line(index, table):
    data = index["tables"].get(table, {})
    line = table + " " + data.get("at", "(chưa thấy Schema::create)")
    if "mapping" in data:
        line += " → " + data["mapping"] + " [" + data["status"] + "]"
    if "legacy" in data:
        line += " → " + data["legacy"]
    return line


def lookup(index, terms: list[str], limit=18) -> list[str]:
    words = [fold(t) for t in terms if fold(t)]
    if not words or limit < 1:
        return []
    candidates = []
    for route in index["routes"]:
        handler = route["handler"] or {}
        sources = [index["services"][i] for i in route["services"]]
        names = [route["action"]] + [s["name"] for s in sources if s["name"]]
        direct = fold(" ".join(names + [route["url"], route["controller"]] + route["access"]))
        models = handler.get("models", [])
        tables = [index["models"][k]["table"] for k in models] + handler.get("tables", [])
        other = fold(" ".join(models + tables + [s["at"] for s in sources] +
                              [caller for s in sources for caller in s["calls"]]))
        score = sum(10 if word in direct else 1 if word in other else 0 for word in words)
        if score:
            exact = any(fold(name) in words for name in names)
            calls = sum(len(s["calls"]) for s in sources)
            starts = any(fold(route["action"]).startswith(word) for word in words)
            rank = (exact, score, bool(sources), min(calls, 4), starts, -route["url"].count("{"))
            candidates.append((rank, route, sources))

    candidates.sort(key=lambda item: item[0], reverse=True)
    lines, seen, seen_tables = [], set(), set()
    # Keep some space for schema evidence even when the keyword hits many endpoints.
    for _, route, sources in candidates[:max(1, limit // 5)]:
        endpoint = f"{route['method']} /api{route['url']} {route['at']}"
        access = ", ".join(route["access"]) or "kiểm tra middleware"
        for s in sources[:2]:
            via = " → ".join(filter(None, [", ".join(s["calls"][:4]), s["name"] + " " + s["at"]]))
            lines.append(via.strip())
        lines.append(f"{endpoint} [{access}]")
        handler = route["handler"]
        if handler:
            seen.update(handler["models"])
            seen_tables.update(handler["tables"])
            related = ", ".join(handler["models"] + handler["tables"])
            line = f"{route['controller']}::{route['action']} {handler['at']}"
            lines.append(line + (" → " + related if related else ""))
        if route["tests"]:
            lines.append("Test cùng URL " + ", ".join(route["tests"][:3]))
    if not candidates:
        seen.update(name for name in index["models"] if any(w in fold(name) for w in words))
        seen_tables.update(t for t, data in index["tables"].items()
                           if any(w in fold(t + data.get("legacy", "")) for w in words))
    for name in sorted(seen):
        model = index["models"][name]
        table = model["table"]
        pointer = f"({model['reason']}) " + table_line(index, table) if table else "Chưa xác minh"
        lines.append(f"{name} {model['at']} → {pointer}")
        seen_tables.discard(table)
    lines.extend(table_line(index, t) for t in sorted(seen_tables))
    if len(lines) < limit and len(candidates) > max(1, limit // 5):
        lines.append(f"Có {len(candidates)} route liên quan. Thu hẹp theo tên hàm để xem thêm.")
    return lines[:limit]
