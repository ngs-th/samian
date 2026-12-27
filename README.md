# เสมียน · samian.app

**AI-Agent-First Personal Finance & Freelance Operations** — an open-source, self-hostable financial workspace for individuals and freelancers in Thailand, with a managed cloud option for people who want hosting, backups, and AI quota handled for them.

> Wordmark V1: **เสมียน** — "the clerk who helps you keep the books, while you stay the one who signs."

## Why samian.app

Most personal-finance apps are built for manual tapping, and most LINE-based expense bots stop at simple expense notes. `samian.app` is designed around a different idea: **AI agents do the clerical work, and the account owner confirms every financial write.**

It is built for:

- **Individuals** tracking real wallets, cash flow, bills, receivables, and payables.
- **Freelancers and small companies** issuing quotations, invoices, and receipts while tracking WHT and VAT across any date range.
- **AI-assisted workflows** through a native MCP server, mobile receipt capture, and strict confirmation gates.

## Product Model

| Track | What it includes | AI access |
| --- | --- | --- |
| **Open Source (self-hosted)** | Full core ledger, cashflow, documents, and MCP workflows | Bring Your Own Key (BYOK) |
| **Managed SaaS** | Hosting, automated backups, and bundled AI usage quota | Included quota, with clear limits |
| **Future Privacy Tier** | End-to-end encryption added as a separate tier after V1 | Designed to fit the V1 data boundaries |

Open-source users are not required to hold a paid subscription to use core financial workflows with their own AI keys.

## Planned V1 Architecture

- **One Laravel 13 application** organized into clear domain modules.
- **SQLite-per-tenant:** each `TenantAccount` owns a separate database file. Personal and Company workspaces are completely isolated.
- **Livewire 4 + Flux UI 2 (Flux Free)** with a quiet, dark-first Muji-inspired interface, with Bai Jamjuree for headings and Sarabun for body text.
- **Money as integer satang** everywhere; no floating-point arithmetic.
- **Native MCP server** and mobile capture flow that can propose changes, but never commit financial mutations without explicit confirmation or a verified write gate.
- **Data portability:** users can export their complete records in an open machine-readable format.
- **Honest protection level in V1:** transport uses HTTPS, while each tenant SQLite file is stored **plaintext on disk** in S1 (`protection: "plaintext"` in the manifest, key fields `null`; no at-rest encryption claim). The manifest and key seams are E2EE-ready for the future encrypted-at-rest and end-to-end encryption tiers.

```mermaid
flowchart LR
    Mobile["Mobile Capture App"] --> Core["samian.app Core"]
    MCP["External AI Agents via MCP"] -->|Scoped read / gated write| Core
    Core -->|BYOK or managed quota| AI["AI Model Providers"]
    SaaS["Managed Hosting, Backup & Quota"] --> Core
```

### Core domains

- Multi-wallet ledger with real accounts and allocation buckets
- Pending receivables and payables, recurring bills, creditors and debtors
- WHT and VAT recording and date-range summaries
- Freelance quotations, invoices, and receipts linked to cash flow
- AI-agent-readable summaries and confirmation-gated MCP writes

## V1 Delivery Plan (E01–E06)

| Epic | Scope |
| --- | --- |
| **E01** | Core ledger and multi-wallet foundation, tenant isolation, integer satang math |
| **E02** | Cash flow, recurring bills, creditors/debtors, and WHT/VAT period summary |
| **E03** | AI-agent-first workflows and native MCP layer with write-confirmation gates |
| **E04** | Android capture companion app for receipts and transaction observations |
| **E05** | Freelance financial documents: quotations, invoices, receipts |
| **E06** | Open-source BYOK packaging and commercial SaaS platform |

## Project Status

This repository is the clean public home for the next phase of `samian.app`. Feature implementation is starting with **E01**, and the codebase is being bootstrapped from scratch without importing any private data or unrelated internal projects.

## Running the scheduler

Login and switch counters keep one cache row per counter key, and a new window replaces that row. The `samian:cache-prune-expired` command deletes the rows of keys that have stopped being used, and Laravel's scheduler runs it every minute. The `samian:session-prune-expired` command deletes expired session rows in small batches every five minutes. A self-hosted install must run the scheduler, or those rows are never removed:

```bash
* * * * * cd /path/to/samian && php artisan schedule:run >> /dev/null 2>&1
```

For local development you can run `php artisan schedule:work` instead.

## Upgrading

Keep the app in maintenance mode while the code and the database change, so neither the old code nor the new code serves requests against the other's data:

```bash
php artisan down
# switch to the new code and install dependencies
php artisan migrate --force
php artisan up
```

If two accounts share one email address apart from letter case, the migration stops without changes and names their user ids. Keep the app down, resolve them by hand and run the migration again.

## Contributing

The project is preparing its contribution guidelines. Until then:

- Keep all personal, customer, and financial data out of issues and pull requests.
- Do not commit secrets, environment files, databases, or backups.
- Follow the conventions in [AGENTS.md](AGENTS.md) for money handling, tenant isolation, and UI.

## License

**License selection is pending.** A license has not been chosen or announced yet. Please do not assume any license terms until the project owner publishes one.
