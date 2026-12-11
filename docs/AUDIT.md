# Alpha audit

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
