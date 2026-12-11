# Redux Pods Importer · 0.1.0-alpha

**Developer alpha — staging only.** A standalone, local-first CSV import workspace for meta-backed Pods post types. The UI uses WordPress's bundled React (`wp.element`), so the installable ZIP requires no npm build, Node server, CDN, or separate hosting. The interface is styled like a modern SaaS product; it is not a literal Next.js application.

## Install and evaluate
1. Clone a client site to staging and take a database backup. Confirm WordPress 6.5+, PHP 8.0+, Pods active, REST API available, and pretty permalinks. The initial target is Pods 3.3.9.2; actual compatibility has not yet been tested.
2. Upload the plugin ZIP in Plugins → Add New → Upload Plugin, activate, and open Redux Importer in the admin sidebar.
3. Choose a CSV and explicitly select the target Pod. Review automatic matches. A normalized slug column is mandatory. New records are drafts; existing status is preserved by design. Published/private/scheduled updates require a separate explicit approval.
4. Run preflight. Inspect all row identities and warnings. Correct any blocked rows before execution. On Miracle Plumbing, first use the one-record water heater test file with Update existing only. Expected: one update, zero creates; if not, STOP. Inspect Pods fields, HTML, status, ID and Elementor dynamic tags after a staging execution.
5. Download the report, clear the session, and check the actual content. See docs/ACCEPTANCE.md for release gates.

## Implemented in this alpha
- Discover meta-backed Pods post types and field definitions through Pods API.
- CSV UTF-8 parsing, BOM, multiline quoted cells; comma, tab, semicolon. Limits: 4 MiB, 200 data rows, 200 columns per file.
- Exact-name and unambiguous normalized label/alias mapping; manual overrides, filtering, skip fields.
- Slug-scoped create/update/upsert, draft-only creation, explicit live-update approval, blank preservation option, duplicate and missing relationship checks.
- Ordinary text, paragraph, WYSIWYG (safe HTML), numeric, currency, phone, email, website, boolean, single/multiple post relationships (ID, slug, then exact title).
- Six allowlisted Yoast metadata destinations if Yoast is active. No automatic canonicals, robots or OG image updates. Reindex and verify Yoast separately.
- Server preflight, user-bound one-hour transient sessions, sequential one-record requests, execution stop on first error, report CSV. Admin capability and REST nonce checks. No arbitrary meta writes, deletion, or template rendering.
- Scoped responsive dark/light UI with transparent Redux brand icon, upload, mapping, preflight, execution and basic Pods explorer.

## Known limitations and risks
Not tested against a running WordPress/Pods installation. PHP syntax and isolated helper tests are not integration testing. There is no transactional rollback; a failed row may be partly written and a new draft may remain. Do not use on production until integration, authorization, metadata fidelity and browser tests pass. The importer checks post modification time/status and current schema, but not every meta-only concurrent change. Do not edit target posts or Pods concurrently. Native Pods validators, field permissions, bidirectional and conditional logic, custom relationship query restrictions, and save hooks need integration verification. Relationship target types other than posts, repeaters, files, date fields, taxonomies, advanced content types, exports, saved presets, persistent history, rollback and background jobs are not implemented. The UI does not yet show a per-field before/after diff or support session resume. Source data and plans are stored in user-keyed server transients; expired transients may remain in the database until cleanup. Clear the session after use. A fatal interruption may leave a site-wide execution lock; inspect the affected record and logs before a developer removes the `rpi_execution_lock` option, and run a new preflight. Do not treat a successful report as proof of field fidelity; inspect real Pods values.

## Source layout
- `redux-pods-importer.php`: bootstrap, admin screen and asset loading
- `includes/engine.php`: schema discovery, parsing, mapping, validation and writes
- `includes/rest.php`: REST boundary, sessions and execution
- `assets/app.js`, `assets/app.css`: React UI and scoped theme
- `assets/icon-*.png`: approved transparent icon, 32/128/512px
- `tests/smoke.php`: offline smoke tests (CLI only)
- `PRD.md`, `AGENTS.md`, `CLAUDE.md`, `docs/`: development handoff

## Local checks
```sh
php -l redux-pods-importer.php
php -l includes/engine.php
php -l includes/rest.php
node --check assets/app.js
php tests/smoke.php
# optional actual CSV/package mapping check (external client data folder)
php tests/smoke.php /path/to/miracle-fixtures
```
No client CSVs or credentials are bundled. Keep them outside the reusable repository.
