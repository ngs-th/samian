#!/usr/bin/env python3
"""Pre-merge design check for E01-REQ-51..53.

usage: python3 -I tools/design/design_check.py <target-ref>   (default: origin/main)

1. Fails when the target ref does not exist.
2. Reads design/rules.json and design/baseline.json from the TARGET ref, never from the working tree.
   If the target has no design files yet (first introduction), it says so and uses the working tree.
3. Runs check_ui.py on resources against that baseline (fails when a rule rises above it).
4. Compares contrast pairs with the target's design/tokens.json: a pair must not be removed or have its minimum lowered.
5. Regenerates tokens.css from tokens.json in a temp dir: fails on a contrast pair below its minimum,
   and fails when resources/css/tokens.css differs from the generated file (drift).
6. Fails when Tenant::accentColor() returns anything other than CSS variable names.
7. Negative control: every rule must flag at least one line in tools/design/fixtures.
"""
import json, pathlib, re, subprocess, sys, tempfile

ROOT = pathlib.Path(__file__).resolve().parents[2]
TOOLS = ROOT / "tools" / "design"
NAMED = r"(?:red|orange|yellow|green|blue|purple|pink|black|white|gray|grey)"

def git_show(ref, path):
    r = subprocess.run(["git", "show", f"{ref}:{path}"], capture_output=True, text=True, cwd=ROOT)
    return r.stdout if r.returncode == 0 else None

def ref_exists(ref):
    r = subprocess.run(["git", "rev-parse", "--verify", "--quiet", f"{ref}^{{commit}}"], capture_output=True, cwd=ROOT)
    return r.returncode == 0

def run(args):
    r = subprocess.run([sys.executable, "-I", *args], capture_output=True, text=True, cwd=ROOT)
    return r.returncode, (r.stdout + r.stderr).strip()

def pairs(text):
    return {(p["fg"], p["bg"]): (p["min"], set(p.get("modes", ["light", "dark"]))) for p in json.loads(text).get("contrast", [])}

def main(ref):
    if not ref_exists(ref):
        print(f"FAIL unknown target ref: {ref}"); return 1
    failures = []
    tmp = pathlib.Path(tempfile.mkdtemp(prefix="design-check-"))
    rules = git_show(ref, "design/rules.json")
    base = git_show(ref, "design/baseline.json")
    if rules is None or base is None:
        print(f"NOTE {ref} has no design/rules.json or baseline.json yet: first introduction, using the working tree")
        rules = (ROOT / "design/rules.json").read_text(); base = (ROOT / "design/baseline.json").read_text()
    (tmp / "rules.json").write_text(rules); (tmp / "baseline.json").write_text(base)

    code, out = run([str(TOOLS / "check_ui.py"), str(tmp / "rules.json"), "resources", "--baseline", str(tmp / "baseline.json")])
    print(out)
    if code != 0: failures.append("check_ui: violations above the target baseline")
    current_base = tmp / "current-baseline.json"
    code, out = run([str(TOOLS / "check_ui.py"), str(tmp / "rules.json"), "resources", "--save-baseline", str(current_base)])
    if code != 0 or not current_base.exists():
        failures.append("check_ui: could not record the current counts")
    elif json.loads(current_base.read_text()) != json.loads((ROOT / "design/baseline.json").read_text()):
        failures.append("design/baseline.json differs from the current counts: lower it when a count drops, never raise it")

    code, out = run([str(TOOLS / "check_ui.py"), str(tmp / "rules.json"), str(TOOLS / "fixtures")])
    rule_ids = set(re.findall(r'"id":\s*"([^"]+)"', rules))
    flagged = set(re.findall(r"\[([\w-]+)\]", out))
    missing = sorted(rule_ids - flagged)
    print("negative control: rules flagged in fixtures:", len(flagged & rule_ids), "of", len(rule_ids))
    if missing: failures.append(f"negative control: rules that did not flag their fixture: {missing}")

    current_tokens = (ROOT / "design/tokens.json").read_text()
    target_tokens = git_show(ref, "design/tokens.json")
    if target_tokens is None:
        print(f"NOTE {ref} has no design/tokens.json yet: contrast minimums are not compared")
    else:
        now = pairs(current_tokens)
        for key, (minimum, modes) in pairs(target_tokens).items():
            if key not in now: failures.append(f"contrast pair removed: {key[0]} on {key[1]}")
            elif now[key][0] < minimum: failures.append(f"contrast minimum lowered: {key[0]} on {key[1]} {now[key][0]} < {minimum}")
            elif not modes <= now[key][1]: failures.append(f"contrast modes removed: {key[0]} on {key[1]} {sorted(modes - now[key][1])}")

    code, out = run([str(TOOLS / "build_tokens.py"), "design/tokens.json", str(tmp)])
    print(out)
    if code != 0: failures.append("build_tokens: contrast pair below minimum or bad reference")
    generated = (tmp / "tokens.css").read_text() if (tmp / "tokens.css").exists() else ""
    current = (ROOT / "resources/css/tokens.css").read_text()
    if generated != current: failures.append("drift: resources/css/tokens.css differs from tokens.json (regenerate)")

    tenant = (ROOT / "app/Domain/Tenant/Tenant.php").read_text()
    defined = set(re.findall(r"(--[\w-]+)\s*:", current))
    used = set(re.findall(r"var\((--[\w-]+)\)", tenant))
    undefined = sorted(used - defined)
    if undefined: failures.append(f"Tenant::accentColor() uses undefined variables: {undefined}")
    m = re.search(r"function accentColor\(\)[^{]*\{(.*?)\n    \}", tenant, re.S)
    body = m.group(1) if m else ""
    values = [a or b for a, b in re.findall(r"'([^']*)'|\"([^\"]*)\"", body)]
    if not m or not values or any(not v.startswith("var(--") for v in values) or re.search(rf"#[0-9a-fA-F]{{3,8}}\b|\b(?:rgba?|hsla?|oklch)\(|\b{NAMED}\b", body):
        failures.append("Tenant::accentColor() must return only var(--...) names")
    leftover = re.sub(r"\$this->isPersonal\(\)|\breturn\b|[\s?:;]", "", re.sub(r"'var\(--[\w-]+\)'|\"var\(--[\w-]+\)\"", "", body))
    if m and leftover:
        failures.append(f"Tenant::accentColor() has an expression other than var() literals: {leftover!r}")

    if failures:
        print("DESIGN CHECK FAIL"); [print(" -", f) for f in failures]; return 1
    print("DESIGN CHECK PASS"); return 0

if __name__ == "__main__":
    sys.exit(main(sys.argv[1] if len(sys.argv) > 1 else "origin/main"))
