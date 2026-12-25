#!/usr/bin/env python3
"""Find screen code that bypasses the design system.
usage: python3 -I check_ui.py <rules.json> <source_dir> [--save-baseline FILE | --baseline FILE]
Without a baseline: exit 1 on any finding. With one: exit 1 when a rule has more findings than before, so files may move or split.
In CI read the baseline from the TARGET branch, never from the change under review. Exit 2 when no file was scanned."""
import json, re, sys, pathlib

def scan(rules, root):
    count, lines, seen = {}, [], 0
    strip = [re.compile(p, re.S) for p in rules.get("ignore", [])]
    todo = {}
    for r in rules["rules"]:
        for g in r.get("files", rules["files"]):
            for f in root.rglob(g): todo.setdefault(f, []).append(r)
    for f in sorted(todo):
        seen += 1; rel = str(f.relative_to(root)); text = f.read_text(errors="replace")
        for p in strip: text = p.sub(lambda m: "\n" * m[0].count("\n"), text)
        for r in todo[f]:
            if rel in r.get("allow", []): continue
            for m in re.finditer(r["pattern"], text):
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
        for rid, n in total.items():
            old = base.get(rid, {}); o = sum(old.values())
            if n <= o: continue
            bad = 1; print(f"WORSE [{rid}] {o} -> {n}")
            for i, rel, l in lines:
                if i == rid and count[rid][rel] > old.get(rel, 0): print("  ", l)
        print("FAIL" if bad else "PASS"); return bad
    print("\n".join(l for *_, l in lines)); return 1 if lines else 0

if __name__ == "__main__": sys.exit(main(sys.argv[1:]))
