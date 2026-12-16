# Alpha audit

## LocalWP audit follow-up

Alpha.15 preserves and checks raw GUID and publication dates for the target WordPress ID across native saves, restore and draft Trash. Published SEO receipts check the provider index after native metadata verification. The operator can review one published record and request a targeted provider refresh in an indexing-enabled environment. The after-import audit also identified an unrelated Elementor settings write on the same database connection shortly after the service import. The callback responsible remains unidentified. The site owner confirmed the imported content awaits page templates. Placement can be assessed once those templates exist. [Acceptance evidence](RELEASE-ACCEPTANCE.md)

The subsequent administration audit covers navigation, mapping, validation and the redesigned six-step workflow. [Interface audit and design references](UI-REDESIGN.md)


Baseline: main at 00aaa7e. All 17 files from the supplied archive were present and the working tree was clean. GitHub listed main. The scope is a WordPress administrator importing into a selected, meta-backed Pods custom post type. No client installation or credentials are needed for development.

| Priority | Observation in the baseline | Acceptance test |
| --- | --- | --- |
| Critical | The alpha called pods()->fields() and inferred writability from type and a short denylist. In Pods 3.3.9.2 this returns configured fields **and** native object fields. This violates the intended three-field core boundary. | Enumerate only the Pod's configured fields. Exclude native object aliases and protected fields. A CSV cannot map core content, status, IDs as writable data, or attachment/Elementor metadata. |
| High | Successful save return codes did not prove persisted values. Freshness used only post time, status and schema. Meta-only edits or changed relationship selection could escape that check. | Compare current mapped values before writing. Resolve relationship selections again and read back every mapped value through its owning API. |
| High | The global option lock survived process death. The transient cursor offered no caller-visible retry identity and expired along with the only report. | Durable owner-bound receipt, retry-safe expected cursor, interruption visibility and bounded recovery. |
| High | Pods restrictions, group permissions, selection limits and required/default semantics were absent from descriptors. | Identify field/group restrictions and fail closed for unsupported configurations. Explicitly test allowed draft relationships and disallowed statuses. |
| Medium | First-column BOM removal happened after reading the first CSV record. PHP's permissive reader accepted malformed quoting. Normalized aliases could claim one column for multiple destinations. | Verify quoted BOM, malformed CSV, bidirectional ambiguity and manual overrides with executable fixtures. |
| Medium | Only slug matching existed. Public preflight omitted fields to be changed. Every new request returned the cumulative report. UI relied on reconstructing REST paths. | Test scoped identity, per-field diffs, consent, cursor, source preview and both permalink modes. |
| Release gate | Only standalone syntax/helper results accompanied the package. There was no repeatable WordPress environment, client-safe synthetic integration case, rollback verification or browser evidence. | Verify deployment, native read-back, protected data, retries and recovery on disposable WordPress. Independently approve staging. |

Source references for the exact Pods API behavior: [Pods::fields](https://github.com/pods-framework/pods/blob/3.3.9.2/classes/Pods.php), [Whatsit::get_all_fields](https://github.com/pods-framework/pods/blob/3.3.9.2/src/Pods/Whatsit.php), [relationship field API](https://github.com/pods-framework/pods/blob/3.3.9.2/src/Pods/Whatsit/Field.php). The integration suite and test results supply separate runtime evidence.

## Disposition in 0.2.0-alpha.1

The candidate implements the configured-field boundary, server mapping, field-level planning and read-back, typed identities, status-constrained relationships, durable intent, expected cursors and bounded restore. Tests reproduce the expected invariants using synthetic data and in-memory adapters. Real data-store behavior, external save hooks, lock loss on a database reconnect, partial writes and deployment compatibility remain release gates.

We inspected the version-tagged Pods implementation and verified the GitHub main head matches the imported alpha. Direct Git and package download requests failed DNS resolution in this workspace. Docker Compose was absent. A disposable MySQL process could initialize a data directory, but socket binding failed. Current evidence and outstanding acceptance items are recorded in [test results](TEST-RESULTS.md) and the [release report](RELEASE-ACCEPTANCE.md).

## Platform audit · 0.4.0-alpha.1

Inspected the alpha.4 runtime, routes, journal, wizard, CI harness and the installed reference's release notes and interface screenshots. The six Redux sections have runtime counterparts. Export, a preset library, scheduling, connectors and bulk editing had no route or working action. The downloadable CSV was a job report. The simple/advanced switch controlled settings visibility. The wizard was limited to a local CSV. [Feature register and reference evidence](FEATURE-PARITY.md)

| Finding | Resolution and remaining evidence |
| --- | --- |
| Older REST callers could stage without demonstrating review. A legacy plan could survive an upgrade. | Unsigned requests produce review only; explicit staging requires a valid signature and previously unsigned plans cannot advance. Preserve receipts for jobs already started. |
| Different identity strings could match the same physical post twice. | Compare resolved post IDs across all source rows. Regression uses two representations of the same ID; no second row can be approved. |
| Relationship statuses can be an array, a comma-separated option or an older serialized option. | Normalize the native configuration before applying target/status restrictions. Draft relationships remain subject to the actual field and read permissions. |
| A decimal that passes syntax checks can be rounded or reinterpreted by native Pods formatting. | Verified against the installed Pods 3.3.9.2 codecs; preflight rejects lossy inputs. Rechecking format and precision protects approval from a locale/schema change. |
| An operator could lose extensive manual assignments on a repeated job. | The mapper now downloads and checks reusable typed assignments, including exclusions. It does not export input records or carry approval. |
| Upload was coupled to CSV filenames. | TSV, delimited TXT and a bounded single-table ZIP use the same parser, source token, mapping, review and report. Archive extraction to disk is unnecessary. |
| The first clone probe treated an empty destination as a failed match. | Valid empty destinations now report zero. The clone is at the parent-first import stage. A subsequent transactional test created the child fixtures and verified all 160 links. |

An authenticated Chrome run also reached the installed Free importer's upload screen and confirmed the visible local/remote source choices and premium labels. The Redux wizard accepted genuine PHP multipart upload and reviewed a synthetic row against the clone.

The operator ran the read-only probe inside the actual Redux Labs Site Shell. WordPress 7.2 and Pods 3.3.9.2 exposed 47, 41 and 45 supported fields. All six existing services matched by ID. The two child types contained zero records in the editable statuses queried. Those observations establish the starting state, independently of the 96-row synthetic fixture. See [test results](TEST-RESULTS.md).

On the fresh WordPress CI installation, Pods 3.3.9.2 emitted an undefined-variable warning in its unique-field validation while seeding the constraints fixture (`PodsAPI.php`, line 9713). The importer's scoped identity and duplicate checks passed. Installations that display PHP warnings can expose vendor notices in requests; validate custom unique-field workflows against the site's actual Pods version. [Pinned native implementation](https://github.com/pods-framework/pods/blob/3.3.9.2/classes/PodsAPI.php#L9713)
