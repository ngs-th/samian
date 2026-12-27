#!/usr/bin/env python3
"""Find screen code that bypasses the design system.
usage: python3 -I check_ui.py <rules.json> <source_dir> [--save-baseline FILE | --baseline FILE]
Without a baseline: exit 1 on any finding. With one: exit 1 when a rule gains findings in any file.
In CI read the baseline from the TARGET branch, never from the change under review. Exit 2 when no file was scanned."""
import json, re, sys, pathlib

APPLY = re.compile(r"@apply\s+([^;{}]+)")

def apply_only(text):
    """Blank everything except @apply arguments, keeping line numbers."""
    out = list(re.sub(r"[^\n]", " ", text))
    for m in APPLY.finditer(text):
        out[m.start(1):m.end(1)] = m[1]
    return "".join(out)

CSS_COMMENT = re.compile(r"""("(?:\\.|[^"\\\n])*"|'(?:\\.|[^'\\\n])*')|/\*.*?\*/""", re.S)

def strip_css_comments(text):
    return CSS_COMMENT.sub(lambda m: m[1] or re.sub(r"[^\n]", " ", m[0]), text)

def scan(rules, root):
    count, lines, seen = {}, [], 0
    strip = [re.compile(p, re.S) for p in rules.get("ignore", [])]
    todo = {}
    for r in rules["rules"]:
        for g in r.get("files", rules["files"]):
            for f in root.rglob(g): todo.setdefault(f, []).append(r)
    # A rule without its own "files" is a utility-class rule.
    utility = [r for r in rules["rules"] if "files" not in r]
    for f in root.rglob("*.css"): todo.setdefault(f, [])
    for f in sorted(todo):
        seen += 1; rel = str(f.relative_to(root)); text = f.read_text(errors="replace")
        for p in strip: text = p.sub(lambda m: "\n" * m[0].count("\n"), text)
        applied = []
        if f.suffix == ".css":
            text = strip_css_comments(text)
            args = apply_only(text)
            applied = [(r, args) for r in utility]
        for r, body in [(r, text) for r in todo[f]] + applied:
            if rel in r.get("allow", []): continue
            for m in re.finditer(r["pattern"], body):
                count.setdefault(r["id"], {}); count[r["id"]][rel] = count[r["id"]].get(rel, 0) + 1
                lines.append((r["id"], rel, f"{rel}:{text.count(chr(10), 0, m.start()) + 1} [{r['id']}] {' '.join(m[0].split())[:70]} -> {r['fix']}"))
    return count, lines, seen

def main(a):
    rules = json.loads(pathlib.Path(a[0]).read_text()); count, lines, seen = scan(rules, pathlib.Path(a[1]))
    if not seen: print("ERROR no files scanned, check the path"); return 2
    total = {k: sum(v.values()) for k, v in count.items()}
    print(f"files {seen} total {sum(total.values())}", json.dumps(total))
    if len(a) == 4 and a[2] == "--save-baseline":
        pathlib.Path(a[3]).write_text(json.dumps(count, indent=1, sort_keys=True) + "\n"); return 0
    if len(a) == 4 and a[2] == "--baseline":
        base = json.loads(pathlib.Path(a[3]).read_text()); bad = 0
        for rid, files in count.items():
            for rel, n in files.items():
                old = base.get(rid, {}).get(rel, 0)
                if n <= old: continue
                bad = 1; print(f"WORSE [{rid}] {rel}: {old} -> {n}")
                for rule, path, line in lines:
                    if rule == rid and path == rel: print("  ", line)
        print("FAIL" if bad else "PASS"); return bad
    print("\n".join(l for *_, l in lines)); return 1 if lines else 0

if __name__ == "__main__": sys.exit(main(sys.argv[1:]))
