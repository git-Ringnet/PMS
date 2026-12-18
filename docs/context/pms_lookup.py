"""Local retrieval of test, documentation and history references. Never cache their text."""
import re
from pathlib import Path

from context import fold, git, linked


# Search synonyms only. They do not establish a business rule or an import key.
TOPICS = {
    "checkout": ("tra phong", "check out", "fo-chk-bulk"),
    "checkin": ("nhan phong", "check in"),
    "booking": ("dat phong", "dang ky phong", "reservation"),
    "roomplan": ("ke hoach phong", "so do phong", "room plan"),
    "housekeeping": ("buong phong", "nha buong"),
    "invoice": ("hoa don",), "payment": ("thanh toan",),
    "rate": ("ma gia", "gia phong"), "deposit": ("dat coc", "tien coc"),
    "report": ("bao cao", "tc_bc"), "permission": ("phan quyen", "quyen"),
    "service": ("dich vu",), "shift": ("ca lam viec", "giao ca"),
    "fnb": ("fb", "nha hang", "food and beverage"),
    "nightaudit": ("night audit", "sang ngay", "chot ngay"),
    "config": ("cau hinh he thong", "thiet lap he thong"),
    "company": ("cong ty",), "breakfast": ("an sang",),
    "guest": ("khach luu tru",), "room": ("loai phong", "hang phong"),
}
PREFIXES = ("frontend/tests/", "backend/tests/")
LOGS = (".codex/PROJECT_MEMORY.md", ".agents/DAILY_LOG.md")
CHECKOUT = ("previewCheckoutRooms", "checkoutRoom", "checkoutBooking", "submitCheckout")


STOPWORDS = {"hay", "hoac", "sua", "loi", "tim", "giup", "cho", "cua", "xin", "tai", "sao", "the",
             "help", "please", "fix", "bug", "find", "the", "and", "for", "unknown"}


def word_match(value, term):
    return re.search(r"(?<![a-z0-9])" + re.escape(term) + r"(?![a-z0-9])", value)


def topics(query):
    text = fold(query).strip().replace("f&b", "fnb")
    return [name for name, aliases in TOPICS.items()
            if any(word_match(text, term) for term in (name, *aliases))]


def ambiguous(query):
    return len(topics(query)) > 1 and bool(re.search(r"\b(?:hay|hoac|or)\b", fold(query)))


def keywords(query):
    text = fold(query).strip()
    result = topics(query)
    if "checkout" in result:
        result.extend(CHECKOUT)
    # Preserve exact CSS/Vue/backend identifiers or one compact issue ID, but not filler.
    if not result or not re.search(r"\s", text):
        result.extend(w for w in re.findall(r"[\w-]+", query)
                      if 3 <= len(w) <= 80 and not w.isdigit() and fold(w) not in STOPWORDS)
    seen = set()
    return [t for t in result if compact(t) and (compact(t) not in seen and not seen.add(compact(t)))][:10]


def skills(root, terms, query, excel):
    names = ["graphify"]
    if terms:
        names += ["systematic-debugging", "test-driven-development"]
    if excel:
        names.append("xlsx-official")
    flags = set(terms)
    if flags & TOPICS.keys() or re.search(r"controller|api|laravel|backend|\.php", query, re.I):
        names.append("laravel-expert")
    if flags & TOPICS.keys() or re.search(r"frontend|\.vue|\.js|\bui\b", query, re.I):
        names.append("javascript-testing-patterns")
    if re.search(r"migration|schema|\bdb\b|database|import|model|co so du lieu", fold(query)):
        names.append("database-design")
    if "permission" in flags:
        names.append("laravel-security-audit")
    return [f".agents/skills/{name}/SKILL.md" for name in names
            if (root / ".agents/skills" / name / "SKILL.md").is_file()]


def history():
    # Include paths, never subjects, patches, author names or bodies in the cache.
    raw = git("-c", "core.quotePath=false", "log", "--format=@@%h %cs", "--name-only",
              "--no-renames", "-n", "350", "HEAD", "--", "backend/app", "backend/routes",
              "backend/tests", "frontend/src", "frontend/tests", "backend/database/migrations")
    entries = []
    for line in raw.splitlines():
        if re.fullmatch(r"@@[0-9a-f]+ \d{4}-\d\d-\d\d", line):
            entries.append([line[2:], []])
        elif entries and line.endswith((".php", ".js", ".mjs", ".ts", ".vue")):
            entries[-1][1].append(line)
    return entries


def compact(text):
    return re.sub(r"[^a-z0-9]", "", fold(text))


def score(path, needles):
    name = compact(Path(path).stem)
    return sum(1 + int(name.startswith(n)) for n in needles if n in name)


def commits(entries, terms, tests, limit=6):
    keys = [compact(t) for t in terms if compact(t)]
    selected = set(tests)
    ranked = []
    for rev, paths in entries:
        relevant = [p for p in paths if p in selected or score(p, keys)]
        if relevant:
            relevant.sort(key=lambda p: (p not in selected, -score(p, keys)))
            # A test and a source file touched together are clues, not proof of coverage.
            rank = (int(any(p in selected for p in relevant)), -len(paths) if len(paths) > 60 else 0)
            ranked.append((rank, rev + " | " + ", ".join(Path(p).name for p in relevant[:3])))
    ranked.sort(key=lambda x: x[0], reverse=True)
    return [line for _, line in ranked[:limit]]


def tests_for(root, paths, terms, limit=8):
    needles = [compact(t) for t in terms if len(compact(t)) >= 3]
    if not needles:
        return []
    symbols = [t for t in terms if len(t) > 4]
    pattern = re.compile("|".join(map(re.escape, symbols)), re.I) if symbols else None
    ranked = []
    for name in paths:
        if not name.startswith(PREFIXES) or not re.search(r"(Test\.php|\.test\.[cm]?[jt]s)$", name):
            continue
        file = root / name
        if not file.is_file() or linked(file):
            continue
        weight = score(name, needles)
        body = file.read_text(encoding="utf-8", errors="replace") if pattern else ""
        hits = {m[0].lower() for m in pattern.finditer(body)} if pattern else set()
        if weight or hits:
            strong = sum(t.lower() in hits for t in symbols if len(t) > 9)
            ranked.append((weight * 3 + strong * 2 + bool(hits), name))
    ranked.sort(key=lambda pair: (-pair[0], pair[1]))
    return [name for _, name in ranked[:limit]]


def log_matches(lines, pattern, name, limit=6):
    """Link to relevant status/risk sections and dated entries, not full logs."""
    hits = []
    section = ""
    date = (0, 0, 0)
    for i, line in enumerate(lines, 1):
        if re.match(r"^#{1,4}\s", line):
            mark = re.match(r"^#{1,4}\s+([^|]+)", line)
            heading = mark[1].strip().lower() if mark else ""
            detected = re.search(r"\b(20\d{2})[-/](\d{1,2})[-/](\d{1,2})\b", heading)
            if detected:
                date = tuple(map(int, detected.groups()))
            else:
                dmy = re.search(r"\b(\d{1,2})/(\d{1,2})/(20\d{2})\b", heading)
                if dmy:
                    date = tuple(map(int, reversed(dmy.groups())))
            if line.startswith("## ") and not line.startswith("### "):
                section = heading
                if not detected and not re.search(r"\b\d{1,2}/\d{1,2}/20\d{2}\b", heading):
                    date = (0, 0, 0)
        if pattern.search(fold(line)):
            hits.append((i, section, date))
    if not hits:
        return "", 0
    picks = []
    if name == LOGS[0]:
        for wanted in ("current status", "recent changes", "known risks"):
            match = [hit for hit in hits if hit[1] == wanted]
            if match:
                picks.append(match[0][0])
    dated = sorted((hit for hit in hits if hit[2] != (0, 0, 0)),
                   key=lambda hit: (hit[2], -hit[0]), reverse=True)
    for hit in dated[:3] + hits[-2:] + hits[:2]:
        if len(picks) >= limit:
            break
        if hit[0] not in picks:
            picks.append(hit[0])
    return ", ".join(map(str, picks)), len(hits)


def references(root, paths, terms):
    """Line references only. Restrict report work to the assigned source and its rules."""
    keys = [compact(t) for t in terms if compact(t)]
    refs = []
    if not keys:
        return refs
    pattern = re.compile("|".join(re.escape(fold(t)) for t in terms if compact(t)) +
                         "".join("|" + re.escape(alias) for t in terms for alias in TOPICS.get(t, ())))
    for path in LOGS:
        if not (root / path).is_file() or linked(root / path):
            continue
        lines = (root / path).read_text(encoding="utf-8-sig", errors="replace").splitlines()
        locations, total = log_matches(lines, pattern, path)
        if total:
            refs.append(f"{path}:{locations} ({total} dòng khớp; ưu tiên mục hiện trạng, có ngày hoặc mốc đối chiếu)")
    if "report" in terms:
        return refs + [".codex/docs/reports/report_creation_rules.md"]
    ranked = []
    for path in paths:
        if not path.endswith(".md") or not path.startswith((".codex/docs/", "docs/TESTCASE")):
            continue
        if "/reports/" in path or "/evidence/" in path:
            continue
        weight = score(path, keys)
        if not weight and not any(n in compact(path) for n in keys):
            continue
        if not (root / path).is_file() or linked(root / path):
            continue
        text = (root / path).read_text(encoding="utf-8-sig", errors="replace").splitlines()
        line = next((i for i, s in enumerate(text, 1) if pattern.search(fold(s))), None)
        if path.endswith(("checkout_rules.md", "checkout_message_compact.md", "checkout_role_gates.md")):
            weight += 4
        ranked.append((weight, f"{path}:{line}" if line else f"{path} (tên khớp; cần đọc)"))
    return refs + [s for _, s in sorted(ranked, key=lambda pair: (-pair[0], pair[1]))[:6]]
