# Product requirements — Redux Pods Importer

## Purpose
Replace repetitive manual CSV mapping for Pods-backed agency websites. Make it possible to use one reusable installer across clients without adding a frontend runtime or modifying native Elementor widgets. Own the schema-independent import experience, not content rendering.

## User and jobs
Agency developer/admin: select a Pod, upload structured content, map fields, validate records, update or create safely, review execution and download a report. Content editors continue to edit Pods normally; Elementor continues to consume dynamic tags. No client-specific assumptions, file names or URLs in runtime code.

## Product principles
Local-first, explicit target selection, fail closed, preview before writes, deterministic mapping, preserve unrelated content and post IDs. Draft creation only for V1; do not silently publish or move existing URLs. No direct SQL writes to Pods tables. Avoid implying that schema or content is verified by a mere successful import.

## Workflow / UX
Persistent sidebar with Import workspace and Pods explorer. Dark-first obsidian #090B10, elevated #11141D, violet #8C7BFF, mint #79D4AC, structural #292E3A, near-white #F1F3FA; light theme also available. Actual Redux emblem on transparent background, no recreated wordmark. Geist/Inter-style system stack; avoid external font requests. Source → Mapping → Preflight → Execute. Clear status, visible errors, accessible native controls, search/filter, responsive layout, no fake actions. Future: source previews, per-field diffs, keyboard navigation refinements, persistent history/presets.

## Functional scope
V0.1: WordPress post type Pods using meta storage, core title/slug/excerpt, common scalar and WYSIWYG fields, post relationships, six Yoast text fields, create/update/upsert, immutable slug match, manual override, blank preservation, preflight and sequential import with CSV report. Explicit approval for updates to published/private/scheduled content. Limits as documented in README.
V1 release gates: integration tests against supported WP/PHP/Pods versions, safe field permission and conditional logic handling, stable schema discovery, robust relationship constraints, per-field diffs and validation, read-back and audit snapshots, idempotent/resumable execution, tested rollback strategy, security review and reliable browser UX. Do not claim these are implemented in alpha.
Later: saved mapping presets, CSV export, ACTs, taxonomy/user targets, file/media importing, repeaters, dates, scheduling, optional Sheets connector. No external data transmission by default.

## Acceptance / key metrics
Correct post type selected, 100% intended field mappings for supplied Miracle fixtures, zero duplicate service posts, 160 expected parent links resolved when parent records are available, no unintended status/slug/Elementor changes, all errors actionable, zero unauthorized writes. Confirm using database read-back and browser tests, not static mapping alone. See docs/ACCEPTANCE.md.

## Distribution
GPL-2.0-or-later standalone WordPress ZIP. For alpha, use bundled wp.element + plain JS/CSS to remove build dependency. A later React/TypeScript/Vite migration may improve maintainability but must keep self-contained deployment; no Next.js server. No paid import dependency.

## Development candidate after the master assignment

The 0.2.0-alpha.1 candidate adds post-ID and configured unique-field matching, manually mapped canonical URLs, per-field changes, native read-back, persistent owner-bound history and bounded rollback. Local assets still use WordPress React. Refer to docs/ROADMAP.md for active priorities and docs/RELEASE-ACCEPTANCE.md for outstanding qualification.
