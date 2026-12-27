# AGENTS.md — samian.app

Public repository instructions for contributors and AI coding agents. Keep this file free of private paths, customer data, and internal company details.

## Product

**samian.app (เสมียน)** — AI-agent-first personal finance and freelance operations platform for Thailand.

- **Open source, self-hosted:** full core workflows with Bring Your Own Key (BYOK) for AI providers.
- **Managed SaaS:** hosting, backups, and bundled AI model quota (future).
- One email identifies one Account. An Account may own unlimited isolated Subaccounts (TenantAccount workspaces), including multiple workspaces of the same type. Ownership and membership are distinct. See [ADR 0004](docs/adr/0004-subaccounts.md).

## System design

- Always use Domain-Driven Design (DDD). Define business terms, bounded contexts, data owners, invariants and how each operation enforces them.
- After every design, submit the same sanitized revision independently to `codex-advisor[astra]`, `agy-advisor[carbon]` and `claude-advisor[fable]`. Record actual models, findings, disagreements and disposition. Report missing reviews as pending and never silently substitute a model.

## Stack & Conventions

- **Backend:** PHP `^8.3` with `ext-sodium`, Laravel 13, Livewire 4, Flux UI 2 (Flux Free), Tailwind CSS 4, Vite 7+.
- **Data:** SQLite, one database file per `TenantAccount` for both self-hosted and SaaS deployments.
- **Mobile:** Android (Kotlin / Jetpack Compose) capture companion app, planned.
- **AI integration:** native MCP server and MCP clients, with explicit confirmation before any financial write.

### Coding rules

- **Money:** store and calculate all monetary, WHT, and VAT amounts as integer **Satang** (`App\Domain\...\Satang` or equivalent). Never use floats for money.
- **Tenant isolation:** every business record is scoped to one `TenantAccount`, and every query, export, queue job, cache entry, and MCP session must enforce that boundary.
- **Livewire routes:** register page routes with Livewire 4 `Route::livewire(...)` in `routes/web.php`; do not use `Route::get(..., Component::class)` or Volt.
- **UI:** use Flux UI components (`<flux:*>`) for all interactive UI. Keep the Muji dark-first palette, Bai Jamjuree for headings and Sarabun for body text.
- **Design check:** run `composer design-check` before merging any change to views, CSS or `design/` files.
- **Money cells:** monospace, tabular numerals, right-aligned, always two decimals (`฿ 10,400.00`); missing tax values display `—`, an explicit zero displays `฿ 0.00`.
- **Confirmed writes:** AI agents may propose drafts only. Any financial mutation requires explicit user confirmation or a verified one-time write gate (`preflight → gate → store`).
- **No secret data in logs, telemetry, exports, or MCP payloads.**
- **Lean verification:** verify critical financial math, tenant isolation, write gates, and backup restore directly; avoid mandatory full-TDD ceremony.
- **Instruction file hygiene:** `AGENTS.md` is the only agent instruction file in this repository. Never create or restore `CLAUDE.md`, `GEMINI.md`, or `AGENT.md`.

### Database and storage safety

- Never commit `.env`, keys, tokens, runtime databases (`*.db`, `*.sqlite*`), logs, backups, or tenant data.
- Never share one SQLite file across tenants or open a tenant database through a global shared connection.
- Never overwrite an existing tenant database when a tenant is missing, corrupt, or locked.

## Verification expectations

Before claiming work is complete:

1. Run the relevant build and format checks used by the project.
2. For UI, Blade, CSS, or Livewire changes, build assets and inspect the rendered page in a browser.
3. For money, isolation, write-gate, or restore work, record concrete command output or observations.

## License

License selection is pending. Do not assume or add a license file until the project owner announces the license.
