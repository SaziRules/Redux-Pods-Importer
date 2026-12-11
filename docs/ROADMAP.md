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
