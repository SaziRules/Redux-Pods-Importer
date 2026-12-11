# Product requirements — Redux Pods Importer

## Purpose
Replace repetitive manual CSV mapping for Pods-backed agency websites. Make it possible to use one reusable installer across clients without adding a frontend runtime or modifying native Elementor widgets. Own the schema-independent import experience, not content rendering.

## User and jobs
Agency developer/admin: select a Pod, upload structured content, map fields, validate records, update or create safely, review execution and download a report. Content editors continue to edit Pods normally; Elementor continues to consume dynamic tags. No client-specific assumptions, file names or URLs in runtime code.

## Product principles
Local-first, explicit target selection, fail closed, preview before writes, deterministic mapping, preserve unrelated content and post IDs. Draft creation only for V1; do not silently publish or move existing URLs. No direct SQL writes to Pods tables. Avoid implying that schema or content is verified by a mere successful import.

## WordPress administration experience

Use the supplied WP Ultimate CSV Importer screenshot as the benchmark for density, rail composition, typography, buttons and surfaces. On desktop, the Redux rail lives inside WordPress content and puts Import / Update first. On narrow screens it becomes a compact brand header with one contextual action. WordPress keeps control of the native menu, collapse button, toolbar and mobile drawer. Share a rich Redux blue-to-red hero across the six sections, use a compact hero for later wizard steps, and keep operational content on light surfaces. Preserve both supplied emblems and stable screen URLs. Only show supported sources and tools.

The dashboard shows real schema and history counts, working modules, compatibility notices and a saved Easy/Advanced choice. The sequence is Upload → Configure → Field Mapping → Validation → Import → Results. Use a searchable source palette, grouped destination fields, and equivalent drag, touch and keyboard assignments. Offer a compact table that edits the same mapping. Show samples, mapping explanations, filters and an explicit exclusion choice. Show field differences and warnings before approval. During review, the importer must not persist plans or write content. Build the executable plan after confirmation and recheck that its inputs and results match the reviewed plan. Progress and result links come from server receipts.

Settings group personal defaults by task. The Easy view exposes the common path. Advanced controls add matching and parsing configuration. Protection of existing content, explicit live approval and actionable errors apply in every mode. Desktop, narrow mobile, keyboard and screen-reader workflows are release gates.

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

## Data management platform

The product scope now includes import, export, migration and bulk management across WordPress installations. The approved interface remains the presentation contract. The initial supported destination is a meta-backed Pods CPT. Additional destinations must own their discovery, typed validation, writes, read-back and recovery through documented APIs. Users should be able to repeat a workflow without buying an integration, using a licence server or sending client data to Redux.

The local workflow begins with a bounded file or immutable source snapshot, followed by a destination and explicit identity, field assignment, a read-only review, approval, row receipts and recovery. A portable mapping is reusable configuration. Live approval and executable plans belong to a specific source and user. Remote sources, workers, edits and migrations must preserve this distinction. Export will project explicitly selected fields through destination readers and record an owner-bound result.

The functional register defines the scope across formats, sources, integrations, editing, automation and operations. Delivery proceeds by measurable native acceptance milestones. [Feature matrix](docs/FEATURE-PARITY.md) · [Roadmap](docs/ROADMAP.md)
