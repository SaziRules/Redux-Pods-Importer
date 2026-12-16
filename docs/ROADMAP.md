# Development plan and release gates

Alpha.31 delivers portable Pod definitions and record sets from History. Empty-site acceptance covers schema creation, parent-first record review, native HTML and cross-database relationships. Alpha.32 restores optional cyclic references after the target records exist. The next transfer work includes portable attachment binaries, required-only cycle handling on an empty site and qualification on MariaDB and Chromium. [Parity register](FEATURE-PARITY.md) · [Test ledger](TEST-RESULTS.md)


| Order | Deliverable | Measurable acceptance |
| --- | --- | --- |
| 1 | Baseline and disposable environment | Pin WordPress, Pods 3.3.9.2 and Yoast. Create a fresh database, activate and deactivate the packaged plugin, and record the exact versions. |
| 2 | Discovery, parsing and mapping | On three synthetic post types, identify 28 groups and 133 custom fields. Reject unsupported configurations and ambiguous identity. Preview UTF-8 multiline CSV and explain or let the operator override each mapping. |
| 3 | Safe execution | Six existing IDs updated, ten area and eighty child drafts created in order, and 160 related IDs read back via Pods. No content mutations during preflight. Compare pre/post Elementor meta, content, status, permalink slug, attachment and unrelated field values. |
| 4 | Administration and recovery | Test the actual REST permission boundary, mapping review, published-record confirmation, progress and reporting in desktop/mobile browsers. Retries must not advance twice. Recover supported updates without touching unrelated fields. |
| 5 | Release qualification | Pass the pinned integration and browser suites, document supported limits, verify a fresh ZIP install and obtain approval/evidence for a backed-up staging run. Production remains gated on those results. |

Prioritize the Import Workspace, Pods Explorer and recovery history. Keep additional modules hidden until functional. Retain the bundled WordPress React runtime for this iteration. A TypeScript migration is justified only if the current buildless interface cannot be maintained and its workflow has equivalent browser coverage.

## Current qualification and next work

1. The alpha.9 ZIP passed the pinned WordPress/MariaDB and authenticated Chromium matrix. Continue applying that gate to subsequent candidates alongside the separate WordPress 7.2 and SQLite crash and recovery suite. [GitHub acceptance run](https://github.com/SaziRules/Redux-Pods-Importer/actions/runs/49803778299)
2. The backed-up staging run passed for five matched published services, ten draft areas and seventy draft children. The operator excluded the unmatched service and its ten children. The separate 96-row LocalWP audit identified stale SEO rendering and one stored Elementor change. Alpha.15 adds index diagnostics and immutable raw post identity. Trace the page-save callback on a disposable clone. The site owner confirmed the page templates have yet to be built. Check public field placement as a site acceptance task when they are available.
3. Browser admission now accepts large delimited text and JSON Lines with per-owner retention limits and streamed review. The wizard now resumes interrupted uploads of these formats from acknowledged parts. Qualify hosted multipart and binary transport and runtime limits, add resumable review, qualify whole-import rollback on hosted workers, and extend recovery of partially written relationships. Extend native media acquisition and export delivery, add recurring schedules, and qualify additional destination adapters against independent schemas.
4. Continue keyboard, screen-reader and hosted admin qualification, release packaging and compatibility coverage for each runtime change.

## Platform milestones

| Order | Workstream and deliverable | Exit evidence |
| --- | --- | --- |
| A · in qualification | Baseline importer, read-only review, duplicate target detection and native numeric/relationship behavior. Add multiple bounded local formats. | Exercise real multipart upload, review with zero content writes, signed approval and restart. Verify IDs, 160 parent links and protected values via fresh native reads. Qualify an existing populated local clone and a freshly installed ZIP independently. |
| B · in progress | Portable mappings first; then owner-bound named presets, selective CSV export, durable pause/resume and per-row retry eligibility. | Template restores manual mappings/exclusions and rejects schema drift. Export honors field selection, permissions, stable order, limits and CSV formula protection. Stop between two acknowledged rows, reconnect and complete exactly once. |
| C · in progress | XML, JSON, XLSX and XLS ingestion; preview-selected paths/sheets; declarative filters and transforms. | Equivalent inputs across formats produce identical normalized rows. Malformed data, limits and unsupported structures produce actionable row/field errors. Operators preview excluded rows and transformed values. |
| D | WordPress posts/pages, terms, users, local media and new field adapters. Extend Pods only where field restrictions/read-back are understood; add ACF, Meta Box and Rank Math. | Each destination passes two independent schemas, scoped permissions, manual field assignment, native round trip and recovery. Explicitly test nested/repeated relationships, privilege boundaries and preservation of unrelated values. |
| E | WooCommerce product and variation CRUD, stock updates, orders and bulk editing. | Two imports of an identical catalog yield no duplicates; native reads confirm totals, parent links and stock. Preview before bulk edits; test interruption mid-variation and conflict on restore. |
| F | Streaming remote sources, scheduler and unattended export, external SQL readers, service credentials, webhooks and approved cloud destinations. | Prove encryption/ownership for stored secrets, least-privilege access, retry/backoff and cursor persistence. A changed remote source or schema invalidates approval. Exercise revoked credentials, missed schedules and duplicate events. |
| G | Relationship-aware migration bundles, database snapshots and restore tools, translation/specialist adapters, feeds. | Restore a complete backed-up lab to a fresh database, reconcile attachment and relationship IDs and verify protected layouts and URLs. Qualify each destination and explicit scope before exposing it. |

## Delivered and outstanding work

| Workstream | Delivered on local develop | Open work |
| --- | --- | --- |
| Staging and crash recovery | Installed from ZIP, ran independent WordPress processes through forced termination during create, update and restore. Added opt-in Trash and identity-based verification of interrupted draft creations. Verified the approved private backup population. A field-level review recovers supported mixed updates and interrupted rollbacks, including coherent relationship and media selections with original storage evidence. New failed native updates retain their error receipt and can use the same review. | Internally split relationship and media storage, legacy failed receipts without durable write provenance and drafts without durable identity. |
| Processing and history | Durable indexed plans and receipts, streamed browser validation, scheduled starts, safe retry through pre-write snapshot preparation, explicit continuation after verified worker termination, pause and resume, large delimited and JSON Lines uploads and WP-CLI review, editing and deleting individual imports, background whole-import rollback, conflict-checked multi-row rollback and read-only receipt audits including independent physical relationship checks. | Resuming a disconnected review and hosted qualification for long background rollbacks. |
| Mapping and sources | Named import and export presets, ordered field transformations and predicates, flat JSON, JSON Lines, XML, XLSX worksheet and header selection, exact calendar date conversion and cross-column joins and fallbacks. | Nested record paths, binary XLS and more complex expressions. |
| Export, remote data and media | Filtered, paged CSV, TSV, JSON Lines, JSON and XML downloads, export by finished import run with bounded receipt paging, local WP-CLI export from a saved preset or configuration, large provisioned HTTPS sources with retained connection and file digest, and reuse of existing Media Library attachments. | Live transport qualification, recurring feed refresh, export delivery, new media acquisition and additional source providers. |

The [implementation report](IMPLEMENTATION-REPORT.md) links to the release evidence. The [feature-parity register](FEATURE-PARITY.md) tracks individual benchmark capabilities.
