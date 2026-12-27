#!/usr/bin/env python3
"""tokens.json -> tokens.css (Tailwind 4, imported by resources/css/app.css) + tokens.md, and contrast check.
usage: python3 -I build_tokens.py <tokens.json> <out_dir>   exit 1 when a reference or contrast pair fails"""
import json, re, sys, pathlib

FLUX_ALIASES = {
    "--color-accent": "--color-action",
    "--color-accent-content": "--color-action",
    "--color-accent-foreground": "--color-on-action",
}

# Required whatever the contrast list says: inputs draw component.field.border.
REQUIRED_PAIRS = [
    {"fg": "component.field.border", "bg": f"semantic.color.surface-{name}", "min": 3}
    for name in ("base", "raised", "overlay")
]

def load(path):
    data = json.loads(pathlib.Path(path).read_text())
    flat = {}
    def walk(node, name):
        if "$value" in node:
            flat[".".join(name)] = node; return
        for k, v in node.items():
            if not k.startswith("$") and isinstance(v, dict): walk(v, name + [k])
    walk(data["tokens"], [])
    return data, flat

def raw(tok, mode):
    return tok.get("$dark", tok["$value"]) if mode == "dark" else tok["$value"]

def resolve(flat, name, mode, seen=()):
    if name not in flat: raise SystemExit(f"FAIL unknown token: {name}")
    if name in seen: raise SystemExit(f"FAIL token loop: {name}")
    v = raw(flat[name], mode)
    m = re.fullmatch(r"\{(.+)\}", v)
    return resolve(flat, m[1], mode, seen + (name,)) if m else v

def lum(h):
    c = [int(h[i:i+2], 16) / 255 for i in (1, 3, 5)]
    c = [x / 12.92 if x <= .04045 else ((x + .055) / 1.055) ** 2.4 for x in c]
    return .2126 * c[0] + .7152 * c[1] + .0722 * c[2]

def contrast(a, b):
    x, y = sorted((lum(a), lum(b)), reverse=True)
    return (x + .05) / (y + .05)

def css_name(name):
    layer, rest = name.split(".", 1)
    return "--" + rest.replace(".", "-")

def main(src, out):
    data, flat = load(src); out = pathlib.Path(out); fails = []
    for n, t in flat.items():
        if not t.get("$description"): fails.append(f"no description: {n}")
        if n.startswith("component.") and not all(raw(t, m).startswith("{") for m in ("light", "dark")):
            fails.append(f"component token must point to another token: {n}")
        for m in ("light", "dark"):
            value = resolve(flat, n, m)
            # Contrast is computed from RGB only, so alpha or short hex must never get through.
            colour = n.startswith(("primitive.", "semantic.color.")) or value.startswith("#")
            if colour and not re.fullmatch(r"#[0-9a-fA-F]{6}", value):
                fails.append(f"colour must be opaque #rrggbb: {n} {m} {value!r}")
    used = [n for n in flat if not n.startswith("primitive.")]
    light, dark = [], []
    for n in used:
        l, d = resolve(flat, n, "light"), resolve(flat, n, "dark")
        light.append(f"    {css_name(n)}: {l};")
        if l != d: dark.append(f"    {css_name(n)}: {d};")
    defined_css = {css_name(n) for n in used}
    for k, v in data.get("aliases", {}).items():
        if v not in defined_css: fails.append(f"alias {k} points to an undefined variable {v}")
    for k, v in FLUX_ALIASES.items():
        if data.get("aliases", {}).get(k) != v: fails.append(f"alias {k} must point to {v}")
    for k in data.get("aliases", {}):
        if k in defined_css: fails.append(f"alias {k} must not overwrite a token variable")
    alias = [f"    {k}: var({v});" for k, v in data.get("aliases", {}).items()]
    css = ["/* GENERATED from tokens.json. Do not edit by hand. */", "@theme static {", *light, *alias, "}", "", ".dark {", *dark, *alias, "}", ""]
    (out / "tokens.css").write_text("\n".join(css))
    rows = ["| เงื่อนไข | โหมด | ได้ | ต้องได้ | ผล |", "|---|---|---|---|---|"]
    for p in data.get("contrast", []) + REQUIRED_PAIRS:
        for m in p.get("modes", ["light", "dark"]):
            r = contrast(resolve(flat, p["fg"], m), resolve(flat, p["bg"], m)); ok = r >= p["min"]
            rows.append(f"| `{p['fg']}` บน `{p['bg']}` | {m} | {r:.2f} | {p['min']} | {'ผ่าน' if ok else 'ไม่ผ่าน'} |")
            if not ok: fails.append(f"contrast {p['fg']} on {p['bg']} {m} {r:.2f} < {p['min']}")
    md = [f"# Tokens: {data['name']}", "", "> สร้างจาก `tokens.json` ห้ามแก้ไฟล์นี้ด้วยมือ", "",
          "| Token | ตัวแปร CSS | สว่าง | มืด | ใช้เมื่อไร | ห้าม |", "|---|---|---|---|---|---|"]
    for n in used:
        t = flat[n]
        md.append(f"| `{n}` | `{css_name(n)}` | `{resolve(flat,n,'light')}` | `{resolve(flat,n,'dark')}` | {t['$description']} | {t.get('$avoid','')} |")
    (out / "tokens.md").write_text("\n".join(md + ["", "## ความต่างสี", ""] + rows) + "\n")
    print(f"tokens={len(flat)} css_vars={len(used)} contrast_checks={len(rows)-2} problems={len(fails)}")
    for f in fails: print("FAIL", f)
    return 1 if fails else 0

if __name__ == "__main__": sys.exit(main(*sys.argv[1:3]))
