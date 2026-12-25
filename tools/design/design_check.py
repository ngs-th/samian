#!/usr/bin/env python3
"""Pre-merge design check for E01-REQ-51..53.

usage: python3 -I tools/design/design_check.py <target-ref>   (default: main)

1. Reads design/rules.json and design/baseline.json from the TARGET ref, never from the working tree.
   If the target has no design files yet (first introduction), it says so and uses the working tree.
2. Runs check_ui.py on resources against that baseline (fails when a rule rises above it).
3. Regenerates tokens.css from tokens.json in a temp dir: fails on a contrast pair below its minimum,
   and fails when resources/css/tokens.css differs from the generated file (drift).
4. Fails when a CSS variable returned by Tenant::accentColor() is not defined in tokens.css.
5. Negative control: every rule must flag at least one line in tools/design/fixtures.
"""
import pathlib, re, subprocess, sys, tempfile

ROOT = pathlib.Path(__file__).resolve().parents[2]
TOOLS = ROOT / "tools" / "design"

def target_file(ref, path):
    r = subprocess.run(["git", "show", f"{ref}:{path}"], capture_output=True, text=True, cwd=ROOT)
    return r.stdout if r.returncode == 0 else None

def run(args):
    r = subprocess.run([sys.executable, "-I", *args], capture_output=True, text=True, cwd=ROOT)
    return r.returncode, (r.stdout + r.stderr).strip()

def main(ref):
    failures = []
    tmp = pathlib.Path(tempfile.mkdtemp(prefix="design-check-"))
    rules = target_file(ref, "design/rules.json")
    base = target_file(ref, "design/baseline.json")
    if rules is None or base is None:
        print(f"NOTE {ref} has no design/rules.json or baseline.json yet: first introduction, using the working tree")
        rules = (ROOT / "design/rules.json").read_text(); base = (ROOT / "design/baseline.json").read_text()
    (tmp / "rules.json").write_text(rules); (tmp / "baseline.json").write_text(base)

    code, out = run([str(TOOLS / "check_ui.py"), str(tmp / "rules.json"), "resources", "--baseline", str(tmp / "baseline.json")])
    print(out)
    if code != 0: failures.append("check_ui: violations above the target baseline")

    code, out = run([str(TOOLS / "check_ui.py"), str(tmp / "rules.json"), str(TOOLS / "fixtures")])
    rule_ids = set(re.findall(r'"id":\s*"([^"]+)"', rules))
    flagged = set(re.findall(r"\[([\w-]+)\]", out))
    missing = sorted(rule_ids - flagged)
    print("negative control: rules flagged in fixtures:", len(flagged & rule_ids), "of", len(rule_ids))
    if missing: failures.append(f"negative control: rules that did not flag their fixture: {missing}")

    code, out = run([str(TOOLS / "build_tokens.py"), "design/tokens.json", str(tmp)])
    print(out)
    if code != 0: failures.append("build_tokens: contrast pair below minimum or bad reference")
    generated = (tmp / "tokens.css").read_text() if (tmp / "tokens.css").exists() else ""
    current = (ROOT / "resources/css/tokens.css").read_text()
    if generated != current: failures.append("drift: resources/css/tokens.css differs from tokens.json (regenerate)")

    defined = set(re.findall(r"(--[\w-]+)\s*:", current))
    used = set(re.findall(r"var\((--[\w-]+)\)", (ROOT / "app/Domain/Tenant/Tenant.php").read_text()))
    undefined = sorted(used - defined)
    if undefined: failures.append(f"Tenant::accentColor() uses undefined variables: {undefined}")

    if failures:
        print("DESIGN CHECK FAIL"); [print(" -", f) for f in failures]; return 1
    print("DESIGN CHECK PASS"); return 0

if __name__ == "__main__":
    sys.exit(main(sys.argv[1] if len(sys.argv) > 1 else "main"))
