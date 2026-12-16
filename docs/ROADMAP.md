# Development plan and release gates

| Order | Deliverable | Measurable acceptance |
| --- | --- | --- |
| 1 | Baseline and disposable environment | Pin WordPress, Pods 3.3.9.2 and Yoast. Create a fresh database, activate and deactivate the packaged plugin, and record the exact versions. |
| 2 | Discovery, parsing and mapping | On three synthetic post types, identify 28 groups and 133 custom fields. Reject unsupported configurations and ambiguous identity. Preview UTF-8 multiline CSV and explain or let the operator override each mapping. |
| 3 | Safe execution | Six existing IDs updated, ten area and eighty child drafts created in order, and 160 related IDs read back via Pods. No content mutations during preflight. Compare pre/post Elementor meta, content, status, permalink slug, attachment and unrelated field values. |
| 4 | Administration and recovery | Test the actual REST permission boundary, mapping review, published-record confirmation, progress and reporting in desktop/mobile browsers. Retries must not advance twice. Recover supported updates without touching unrelated fields. |
| 5 | Release qualification | Pass the pinned integration and browser suites, document supported limits, verify a fresh ZIP install and obtain approval/evidence for a backed-up staging run. Production remains gated on those results. |

Prioritize the Import Workspace, Pods Explorer and recovery history. Keep additional modules hidden until functional. Retain the bundled WordPress React runtime for this iteration. A TypeScript migration is justified only if the current buildless interface cannot be maintained and its workflow has equivalent browser coverage.

## Current backlog

1. **P0 · execute the pinned native gate.** Verify the checkout on Redux Labs LocalWP and run the candidate ZIP through the existing CI WordPress/Chromium job. Attach version output, 4,292 native value assertions including 160 relationships, preservation counts and the two admin browser runs. Correct any discrepancies and rerun against a freshly provisioned site.
2. **P0 · qualify failure recovery.** Interrupt separate PHP/DB sessions during create, update and rollback. Confirm a contended named lock, stale plans, repeated cursor requests and interrupted rows cannot advance content twice. Verify a subsequent manual reconcile using saved snapshots. Prove the supported restore paths under real Pods/Yoast hooks and check privacy after history removal.
3. **P1 · review the real application.** Verify keyboard and screen-reader behavior, mobile WordPress admin layout, source preview and rich content on a staging clone. Measure memory and latency at all file limits, including a near-4 MiB source and near-limit stored field values. Qualify additional WordPress/PHP versions and database topologies separately.
4. **P1 · staging acceptance.** Obtain an authorized, backed-up staging clone. Execute the one-row update, then dependency-ordered imports. Independently verify all six existing post IDs, 160 native relationship IDs, protected fields, Elementor rendering and Yoast indexing. Record recovery evidence before approving deployment.
5. **Later modules.** Dashboard, Import, Pods Explorer, Import History, Settings and System Status ship in this candidate. Presets and Export require an implemented, tested workflow before receiving menu entries.

## Platform milestones

| Order | Workstream and deliverable | Exit evidence |
| --- | --- | --- |
| A · in qualification | Baseline importer, read-only review, duplicate target detection and native numeric/relationship behavior. Add multiple bounded local formats. | Exercise real multipart upload, review with zero content writes, signed approval and restart. Verify IDs, 160 parent links and protected values via fresh native reads. Qualify an existing populated local clone and a freshly installed ZIP independently. |
| B · started | Portable mappings first; then owner-bound named presets, selective CSV export, durable pause/resume and per-row retry eligibility. | Template restores manual mappings/exclusions and rejects schema drift. Export honors field selection, permissions, stable order, limits and CSV formula protection. Stop between two acknowledged rows, reconnect and complete exactly once. |
| C · in progress | XML, JSON, XLSX and XLS ingestion; preview-selected paths/sheets; declarative filters and transforms. | Equivalent inputs across formats produce identical normalized rows. Malformed data, limits and unsupported structures produce actionable row/field errors. Operators preview excluded rows and transformed values. |
| D | WordPress posts/pages, terms, users, local media and new field adapters. Extend Pods only where field restrictions/read-back are understood; add ACF, Meta Box and Rank Math. | Each destination passes two independent schemas, scoped permissions, manual field assignment, native round trip and recovery. Explicitly test nested/repeated relationships, privilege boundaries and preservation of unrelated values. |
| E | WooCommerce product and variation CRUD, stock updates, orders and bulk editing. | Two imports of an identical catalog yield no duplicates; native reads confirm totals, parent links and stock. Preview before bulk edits; test interruption mid-variation and conflict on restore. |
| F | Streaming remote sources, scheduler and unattended export, external SQL readers, service credentials, webhooks and approved cloud destinations. | Prove encryption/ownership for stored secrets, least-privilege access, retry/backoff and cursor persistence. A changed remote source or schema invalidates approval. Exercise revoked credentials, missed schedules and duplicate events. |
| G | Relationship-aware migration bundles, database snapshots and restore tools, translation/specialist adapters, feeds. | Restore a complete backed-up lab to a fresh database, reconcile attachment and relationship IDs and verify protected layouts and URLs. Qualify each destination and explicit scope before exposing it. |

The reviewed one-row update/restore and three-schema bulk fixture passed against the installed Pods version in Redux Labs. The next native milestone is a fresh ZIP installation, separate-process read-back and interruption/restart against a disposable database, followed by backed-up staging acceptance. The clone inspection tool can establish a read-only baseline before any controlled write. A browser fixture or successful codec call cannot satisfy the database gate. [Feature-by-feature breakdown](FEATURE-PARITY.md)

The alpha.1 packaged baseline passed its native and Chromium gates in [run 48886549115](https://github.com/SaziRules/Redux-Pods-Importer/actions/runs/48886549115). The disposable runner now includes forced termination during create, update and rollback, simultaneous lock contention, post-crash replay, manual reconciliation and snapshot erasure. Record its independent execution before closing the crash gate. Staging requires the backed-up client clone with native read-back and rendered Elementor and Yoast evidence.

The approved execution plan is now row-addressable. A durable WordPress cron worker with pause, resume, consent and current-user permission checks passed a 22-draft native round trip across independent processes after source expiration. Large source ingestion, progressive review and paging of accumulated receipts remain scaling work.

The mapper now includes named owner-scoped presets and ordered source-column transforms and predicates. Applying a preset validates its destination types and current headers, invalidates the old review, and retains explicit exclusions. Advanced expressions, date transforms and remote-source schedules remain future work.

Filtered content export now ships in Pods Explorer. The server binds each cursor to its owner, schema and filters. Browser file handles support incremental writes. Remaining export work includes saved export configurations, remote delivery and relationship migration across sites.

Flat JSON, JSON Lines and XML source readers now share the import review, queue and recovery contracts. Spreadsheets, selectable XML record paths and nested data transforms remain open.

The backed-up client-shaped staging run verified 70 child drafts and 140 parent IDs. The operator excluded the ten rows with the unmatched parent. All eligible child relationships passed. Native Elementor tag and rendered Yoast checks appear in [release acceptance](RELEASE-ACCEPTANCE.md). An unchanged published service template binding is still needed for visual placement acceptance.

Server-provisioned HTTPS feeds now enter the existing review and execution workflow. Live transport qualification, interactive connection management, scheduled polling and cloud-provider adapters remain open.

Native Pods file fields now support parent-preserving Media Library reuse. Ingestion of new media, handling unparented files with explicit ownership consent and remote asset deduplication remain separate work.

WP-CLI now streams large delimited reviews and queues a verified immutable plan. Operator-facing browser intake and progressive browser review retain the existing limits. Admin history pages and downloadable reports use the indexed receipt ledger.
