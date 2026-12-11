# Development plan and release gates

| Order | Deliverable | Measurable acceptance |
| --- | --- | --- |
| 1 | Baseline and disposable environment | Pin WordPress, Pods 3.3.9.2 and Yoast. Create a fresh database, activate and deactivate the packaged plugin, and record the exact versions. |
| 2 | Discovery, parsing and mapping | On three synthetic post types, identify 28 groups and 133 custom fields. Reject unsupported configurations and ambiguous identity. Preview UTF-8 multiline CSV and explain or let the operator override each mapping. |
| 3 | Safe execution | Six existing IDs updated, ten area and eighty child drafts created in order, and 160 related IDs read back via Pods. No content mutations during preflight. Compare pre/post Elementor meta, content, status, permalink slug, attachment and unrelated field values. |
| 4 | Administration and recovery | Test the actual REST permission boundary, mapping review, published-record confirmation, progress and reporting in desktop/mobile browsers. Retries must not advance twice. Recover supported updates without touching unrelated fields. |
| 5 | Release qualification | Pass the pinned integration and browser suites, document supported limits, verify a fresh ZIP install and obtain approval/evidence for a backed-up staging run. Production remains gated on those results. |

Prioritize the Import Workspace, Pods Explorer and recovery history. Keep additional modules hidden until functional. Retain the bundled WordPress React runtime for this iteration. A TypeScript migration is justified only if the current buildless interface cannot be maintained and its workflow has equivalent browser coverage.
