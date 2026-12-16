# Agent operating instructions

Read the [project handoff](HANDOFF.md) for the latest verified release, the paused acceptance run and its restart instructions.

Read PRD.md, README.md, docs/ARCHITECTURE.md and docs/ACCEPTANCE.md before changing code. Treat README limitations as real blockers, not features. The repository contains an executable development alpha, not a production-certified product.

## Rules
- Never run writes against a client production site. Use a disposable local WordPress or backed-up staging clone; obtain explicit human approval before any real client import.
- Keep runtime generic. No Miracle Plumbing fixtures, credentials, tokens or environment-specific URLs in the distributable. No external telemetry or dependency on a licence server.
- Use Pods public APIs for custom fields and relationship writes; WordPress APIs for core and allowlisted Yoast metadata. No SQL writes to Pods tables. Do not alter Elementor post meta, existing permalink, post type, status, featured images, or unrelated metadata.
- REST authorization must remain server-side: capability, nonce, owner binding, target and field allowlists, fresh validation, explicit live-update consent. Never trust browser-provided IDs, mappings or plan results without validation. Escape UI output, sanitize safe HTML, avoid CSV formula injection.
- New posts are drafts. Match existing by post type + normalized slug. Block ambiguous matches; no arbitrary duplicate suffixes. Preserve blank fields by default. Never silently discard errors or label partial writes successful.
- One agent owns one task/branch. Keep changes reviewable; add tests and update docs. Do not claim tests passed unless actually executed. Do not overwrite another agent's work.

## First tasks for Codex
1. Set up disposable WordPress + exact Pods 3.3.9.2 and Yoast test environment (wp-env/Docker or existing staging clone). Verify public API return shapes and post relationship configuration. Add integration tests covering every release gate.
2. Audit alpha engine, especially required/conditional/read-only fields, relationship query constraints, schema change detection, native save result and read-back. Improve per-field diff and snapshot/rollback before production.
3. Verify admin asset loading and REST routing including plain permalinks. Add job persistence, safe lock recovery, structured errors and automated integration tests. Commit each task separately.

## Frontend agent

Use WP Ultimate CSV Importer as the primary workflow reference. The supplied ref.png defines the visual benchmark. Keep the branded product rail inside the WordPress content area. WordPress owns its native sidebar, toolbar, folding and mobile drawer. Keep the full-color Redux emblem in the workspace, the supplied white icon in WordPress, local Geist typography and cobalt actions. Retain stable native screen URLs. Scope every layout rule to the plugin root. Use the Redux blue-to-red gradient for the section hero and a compact version during mapping and execution.

Keep source upload local. Offer visual source-to-field assignment and the compact table as two views of the same configuration. Support pointer, keyboard and touch. Preserve the read-only review, separate confirmation, live-record consent and actual server receipts in both views.

Prioritize mapping workflows with more than 100 custom fields. Exercise synthetic data in development, then verify the six steps and screenshots on an authorized local site. Keep fixture results out of the runtime. Read docs/UI-REDESIGN.md for design decisions.

## Review agent (Claude Code)
Independent security/data integrity review: REST nonce/capabilities, ID ownership, path/upload handling, HTML and CSV injection, update status/slug preservation, Pods constraints, stale sessions, concurrency, partial writes, reindexing and privacy. Add adversarial tests. Report findings with severity and reproducible steps. Do not sign off until critical/high issues fixed and integration suite passes.

## Current development workflow

Use develop for integration and a feature branch per workstream. Read docs/AUDIT.md, docs/ROADMAP.md and docs/RECOVERY.md before changing the import or restore contract. ID and supported unique-field matching are now available. Preserve an existing slug for every matching strategy.

Generate the distribution through scripts/package.py. Use tests/integration/run.sh with its freshly provisioned database for the native acceptance gate. Set RPI_BROWSER=1 for the WordPress admin browser test. Report separately which checks ran against in-memory doubles, real WordPress and staging. Keep historical alpha evidence in docs/TEST-RESULTS.txt and record current evidence in docs/TEST-RESULTS.md.

Use docs/FEATURE-PARITY.md to distinguish workflows that ship from platform milestones. Keep a local format or portable mapping on the same signed preflight path. Register a new module only when its action and recovery or read-back behavior can be tested. Record native codec tests separately from database writes and browser fixtures separately from authenticated site tests.
