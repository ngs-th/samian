#!/usr/bin/env python3
"""Pre-merge design check for E01-REQ-51..53.

usage: python3 -I tools/design/design_check.py <target-ref>   (default: origin/main)

1. Fails when the target ref does not exist.
2. Checks both target and working rules against the TARGET baseline.
   On first introduction, derive only the approved legacy exceptions from target resources.
3. Runs check_ui.py on resources against that baseline (fails when a rule rises above it).
4. Compares contrast pairs with the target's design/tokens.json: a pair must not be removed or have its minimum lowered.
5. Regenerates tokens.css from tokens.json in a temp dir: fails on a contrast pair below its minimum,
   and fails when resources/css/tokens.css differs from the generated file (drift).
6. Fails when Tenant::accentColor() returns anything other than CSS variable names.
7. Every rule must flag a fixture. The application must import tokens after Flux
   and must not redeclare token variables.
"""
import json, pathlib, re, subprocess, sys, tempfile

ROOT = pathlib.Path(__file__).resolve().parents[2]
TOOLS = ROOT / "tools" / "design"
NAMED = r"(?:red|orange|yellow|green|blue|purple|pink|black|white|gray|grey)"

# On the first merge there is no target ruleset to enforce these IDs yet.
INITIAL_RULES = {
    "raw-color", "palette-color", "flux-color", "inline-color", "breakpoint", "css-breakpoint",
    "shadow-gradient", "raw-control", "raw-text-size", "css-color", "svg-color", "raw-type",
    "css-shadow-gradient", "callout-tone", "token-opacity", "css-type",
}

def git(*args):
    return subprocess.run(["git", *args], capture_output=True, text=True, cwd=ROOT, check=True).stdout

def check_imports():
    css = (ROOT / "resources/css/app.css").read_text()
    css = re.sub(r"/\*.*?\*/", " ", css, flags=re.S)
    # Only unconditional imports in the stylesheet preamble are effective.
    imports = []
    while match := re.match(r"""\s*@import\s+(['"])([^'"]+)\1\s*;""", css):
        imports.append(match[2])
        css = css[match.end():]
    flux = "../../vendor/livewire/flux/dist/flux.css"
    tokens = "./tokens.css"
    return imports.count(flux) == imports.count(tokens) == 1 and imports.index(flux) < imports.index(tokens)

def redeclared_tokens(generated):
    """Token values are set in tokens.css only; contrast is checked there."""
    names = set(re.findall(r"(--[\w-]+)\s*:", generated))
    # Strings are matched first so that "/*" inside a glob does not start a comment.
    comments = re.compile(r"""("(?:\\.|[^"\\\n])*"|'(?:\\.|[^'\\\n])*')|/\*.*?\*/|\{\{--.*?--\}\}""", re.S)
    found = []
    for f in sorted((ROOT / "resources").rglob("*")):
        rel = f.relative_to(ROOT).as_posix()
        if not f.name.endswith((".css", ".blade.php", ".js")) or rel == "resources/css/tokens.css":
            continue
        text = comments.sub(lambda m: m[1] or " ", f.read_text(errors="replace"))
        for name in sorted(names):
            n = re.escape(name) + r"(?![\w-])"
            # name: value, 'name': value (style objects) and setProperty(name, value)
            if re.search(rf"""(?<![\w-]){n}['"`]?\s*:|setProperty\(\s*['"`]{n}""", text):
                found.append(f"{rel} redeclares {name}")
    return found

def run(args):
    r = subprocess.run([sys.executable, "-I", *args], capture_output=True, text=True, cwd=ROOT)
    return r.returncode, (r.stdout + r.stderr).strip()

def initial_baseline(revision, working, baseline, tmp):
    # No checked-in baseline yet. Only pre-existing controls and breakpoints
    # may survive, in the same files. Never trust counts from the proposed PR.
    sources = tmp / "resources"
    for name in git("ls-tree", "-r", "--name-only", revision, "--", "resources").splitlines():
        if not name.endswith((".blade.php", ".js")): continue
        dest = tmp / name
        dest.parent.mkdir(parents=True, exist_ok=True)
        dest.write_text(git("show", f"{revision}:{name}"))
    code, out = run([str(TOOLS / "check_ui.py"), str(working), str(sources), "--save-baseline", str(baseline)])
    if code != 0: raise ValueError(f"cannot scan target resources: {out}")
    counts = json.loads(baseline.read_text())
    # 7 controls in Blade and 1 button that resources/js/app.js already builds.
    limits = {"breakpoint": 27, "raw-control": 8}
    baseline.write_text(json.dumps({k: counts.get(k, {}) for k in limits}))
    for rule, limit in limits.items():
        if sum(counts.get(rule, {}).values()) > limit:
            raise ValueError(f"target exceeds initial {rule} allowance of {limit}")

def pairs(text):
    return {(p["fg"], p["bg"]): (p["min"], set(p.get("modes", ["light", "dark"]))) for p in json.loads(text).get("contrast", [])}

def main(ref):
    with tempfile.TemporaryDirectory(prefix="design-check-") as directory:
        try:
            return check(ref, pathlib.Path(directory))
        except subprocess.CalledProcessError as e:
            print(f"FAIL git {e.cmd[1]} for {ref}: {e.stderr.strip()}")
        except (OSError, ValueError, KeyError, TypeError) as e:
            print(f"FAIL design input: {e}")
        return 1

def check(ref, tmp):
    failures = []
    try:
        revision = git("rev-parse", "--verify", "--end-of-options", f"{ref}^{{commit}}").strip()
    except subprocess.CalledProcessError:
        print(f"DESIGN CHECK FAIL\n - target ref {ref} is not available, nothing was compared. "
              "Fetch it first (git fetch origin main; a shallow CI checkout needs full history).")
        return 1
    paths = ["design/rules.json", "design/baseline.json", "design/tokens.json"]
    present = set(git("ls-tree", "--name-only", revision, "--", *paths).splitlines())
    working = ROOT / "design/rules.json"
    baseline = tmp / "baseline.json"
    target_tokens = None
    required = INITIAL_RULES
    rulesets = [working]
    if not present:
        print(f"NOTE {ref} has no design files yet: first introduction, scanning target resources")
        initial_baseline(revision, working, baseline, tmp)
    elif present != set(paths):
        print(f"FAIL incomplete design files in {ref}: {sorted(set(paths) - present)}")
        return 1
    else:
        target = tmp / "rules.json"
        target.write_text(git("show", f"{revision}:design/rules.json"))
        baseline.write_text(git("show", f"{revision}:design/baseline.json"))
        target_tokens = git("show", f"{revision}:design/tokens.json")
        required = {r["id"] for r in json.loads(target.read_text())["rules"]}
        if target.read_text() != working.read_text():
            rulesets.insert(0, target)

    ids = [r["id"] for r in json.loads(working.read_text())["rules"]]
    if len(ids) != len(set(ids)): failures.append("duplicate rule ID")
    if missing := sorted(required - set(ids)):
        failures.append(f"rules removed: {missing}")

    scanner = str(TOOLS / "check_ui.py")
    for rules in rulesets:
        label = "working" if rules == working else "target"
        code, out = run([scanner, str(rules), "resources", "--baseline", str(baseline)])
        print(label, out)
        if code != 0: failures.append(f"{label} check_ui: scan failed or violations above the target baseline")

        code, out = run([scanner, str(rules), str(TOOLS / "fixtures")])
        # Without a baseline the scanner exits 1 and names each violation.
        hits = set(re.findall(r"^([^:\n]+):(\d+) \[([\w-]+)\]", out, re.M))
        if code != 1 or not hits:
            failures.append(f"{label} fixture scan failed: {out}")
            continue
        rule_ids = {r["id"] for r in json.loads(rules.read_text())["rules"]}
        flagged = {rid for _, _, rid in hits}
        if rules == working:
            for forms in (TOOLS / "fixtures/forms.blade.php", TOOLS / "fixtures/forms.css"):
                for line, example in enumerate(forms.read_text().splitlines(), 1):
                    for rid in re.findall(r"expect: ([\w-]+)", example):
                        if (forms.name, str(line), rid) not in hits:
                            failures.append(f"{rid} missed {forms.name}:{line}")
        print(label, "negative control: rules flagged in fixtures:", len(flagged & rule_ids), "of", len(rule_ids))
        if missing := sorted(rule_ids - flagged):
            failures.append(f"{label} rules that did not flag their fixture: {missing}")

    current_base = tmp / "current-baseline.json"
    code, out = run([scanner, str(working), "resources", "--save-baseline", str(current_base)])
    if code != 0 or not current_base.exists():
        failures.append("check_ui: could not record the current counts")
    elif json.loads(current_base.read_text()) != json.loads((ROOT / "design/baseline.json").read_text()):
        failures.append("design/baseline.json differs from the current counts: lower it when a count drops, never raise it")

    if not check_imports():
        failures.append("resources/css/app.css must import ./tokens.css once after Flux")

    current_tokens = (ROOT / "design/tokens.json").read_text()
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

    failures.extend(redeclared_tokens(current))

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
