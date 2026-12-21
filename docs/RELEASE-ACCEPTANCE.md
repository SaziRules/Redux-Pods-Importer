# Release acceptance

## 21 December · 1.0.0 release qualification

The paused clean-site `.pods.zip` package acceptance test from 16 December ran end-to-end from a fresh empty WordPress 7.2, Pods 3.3.9.2, Yoast 29.0 and SQLite installation. Upload preview left content tables unchanged, confirmation created all three Pod definitions (47, 41 and 45 fields across 28 groups), and signed create-only imports produced 5, 10 and 70 drafts. Independent native read-back verified all **3 definitions, 28 groups, 133 fields, 85 drafts, 4,645 exported cells, 140 destination parent links across all three Pods relationship representations and 595 Yoast metadata values**.

Version `1.0.0` (`dist/redux-pods-importer-1.0.0.zip`, 43 files, SHA-256 `3310413c153c00d1f032c93f515e6c62ce328e1ff47078aaa7f6917b4347e9de`) also closes four engine validation edge cases (blank boolean clearing with `preserve_blank = false`, required checkbox boolean preflight, blank `post_title` update rejection before custom-field writes, and `trash` / `auto-draft` exclusion from `post_title` lookups) and passed the disposable WordPress 7.2 + Pods 3.3.9.2 + Yoast 29.0 lifecycle, admin isolation, constraint, separate-process crash recovery, standalone PHP/Pods codec, JSDOM and Apple WebKit suites. Hosted MariaDB 10.11 and Chromium acceptance runs automatically via `.github/workflows/acceptance.yml` on `develop` and `main`. [Executed evidence](TEST-RESULTS.md)

## 16 December · LocalWP post-import audit

The user's three completed imports produced 96 receipts, five published updates and 91 drafts. A fresh site SQL export and an independent transaction-log reconstruction agreed on all audited native records. All 5,348 source cells matched the uploads. Native Pods and WordPress reads confirmed 160 parent IDs, 576 mapped Yoast values and 165 preserved public or attachment URLs. The audit used read-only private copies with the installed WordPress, Pods, Yoast and theme code. All 94 primary attachment files and 338 registered variants had identical SHA-256 hashes in LocalWP and the separate private staging file copy. The dated SQL baseline contains database records only.

Two populated source columns had no destination. Nineteen rows carrying an editorial existing-live label created drafts alongside existing same-slug pages of a different type. One unmatched service draft received ten child references. This differs from the earlier staged exclusion. Five published records had a re-encoded GUID and stale rendered SEO. Eight text settings on an unrelated Elementor page changed ampersand representation with equivalent decoded text. Native WordPress and Elementor rendering against the two read-only snapshots produced identical hierarchy, classes, headings, links, image attributes and widget text across all 68 element occurrences on that page. The transaction log identifies the connection and timing of the Elementor write. The responsible PHP callback remains unverified. The alpha.18 receipt audit independently compared 4,843 saved values on the same export using WP-CLI and a write-blocked database. It reproduced the five SEO notices and identified ten older rows with a different schema signature and no physical fingerprints. No repair or reindex was performed on client data. On the five updated service URLs, the native main region contained only the title. None of the 63 populated source passages checked appeared there. The installed Elementor header and footer rendered, and the single-post template was assigned to blog posts. The site owner confirmed that page templates for the imported content have yet to be built. The title-only render is expected. Site-level placement verification is deferred until those templates exist. Public URL preservation and native field agreement passed. An unconditional release sign-off remains open.

Alpha.22 repeated the receipt audit on the write-blocked copy of the LocalWP export. Across 80 child records, all 160 parent selections matched the independent CSV audit in each configured store. Individual WordPress metadata, packed Pods metadata and the relationship table accounted for 480 successful comparisons. The audit reproduced the five published Yoast index warnings and the ten older schema signatures. The database file hash matched before and after. The per-reference results are retained with the private evidence.

## Published alpha.9 package

Commit `080211b` on `develop` contains the tested alpha.9 release. The published acceptance job passed on WordPress 6.8.3, PHP 8.2.29 and MariaDB 10.11.11. Chromium at 1280 and 375 px used native WordPress HTTP endpoints, completed a signed import, downloaded the report, edited the saved import and deleted it after confirmation. The 31-file plugin ZIP has SHA-256 `2401b2d0709a2d7be3f466590dbcd249542d37c36776e482b3d3e58ff4b21aa0`. The build-time qualification note in the ZIP predates this result. [GitHub acceptance run](https://github.com/SaziRules/Redux-Pods-Importer/actions/runs/49803778299) · [Tested build artifact](https://github.com/SaziRules/Redux-Pods-Importer/actions/runs/49803778299/artifacts/17004141858)

## December 16 private staging run

A private copy of the Redux Labs SQL backup restored all 60 tables and 16,808 rows. Per-table counts matched the dump. The copy ran WordPress 7.2, Pods 3.3.9.2, Hello Elementor, Elementor 4.4.3, Elementor Pro 4.2.1 and Yoast 29.0 on SQLite. HTTP calls and mail were disabled. Tests entered WordPress through its PHP request and template APIs. The supplied public domain was outside the test.

| Staging check | Observed result |
| --- | --- |
| One published service | One approved update, zero creates, all 52 mapped values read back. The ID, permalink slug, published status, author, parent and post content matched the backup. |
| Remaining services | The six-row review found four additional updates, one already-current service and one unmatched slug. Five matching records accounted for 264 verified mapped values across the complete file. All six original published service IDs survived. |
| Service areas | Ten drafts created, 465 mapped values verified. |
| Area services | The original 80-row review blocked 10 rows on one unresolved parent identity. A separately reviewed batch of 70 matching children produced 70 drafts and 3,555 verified values. A fresh WordPress process independently resolved all 140 parent IDs against the source slugs. The operator excluded the unmatched service and its ten dependent rows. All 140 links in the approved population passed. |
| Rendering and indexing | A fresh front-end request for each of the five matched services resolved to the original ID. The installed Elementor Pro Pods tags returned the expected heading and body across all four required fields on all five services. All twenty values also appeared in the output of native Elementor heading and text-editor widgets instantiated on the clone. The comparison used WordPress typography and ignored layout whitespace. Each rendered Yoast title, description and canonical path matched its record. The backup has no published service-specific Elementor template using those tags, so its actual template placement remains unverified. After enabling Yoast’s local indexing filter and reindexing the copy, the rendered document had exactly one matching title and description and one canonical tag. |
| Content preservation | Standard post, page and Elementor template records, their stored content and non-cache metadata, service identity and protected builder/thumbnail metadata matched the backup. Rendering populated Elementor’s CSS, element and page-assets caches. |
| Qualification boundary | The client-data run used a private SQLite clone. The published MariaDB and HTTP tests used synthetic data. The supplied website URL did not provide an authenticated hosted staging session. |

The operator explicitly retained the existing published service and excluded its unmatched source row and ten child rows. The accepted staging population is five matched services, ten areas and seventy area services. The private database and source data stay outside the product repository.

## 0.4.0-alpha.1 development candidate

The local clone confirmed discovery of all 133 configured fields and 28 groups, native scalar reads for six existing records and six unblocked identity matches. The live Chrome wizard uploaded a TSV, reviewed one skipped row and confirmed rejection of an invalid REST nonce. Local source handling, native numeric codecs, mandatory review and mapping templates passed their regression suites. Use the ZIP for development evaluation. [Evidence and archive checksum](TEST-RESULTS.md)

GitHub verified fresh ZIP activation and committed fresh-process read-back on a second WordPress version. The packaged desktop and mobile browser gate is tracked by the [current develop acceptance workflow](https://github.com/SaziRules/Redux-Pods-Importer/actions/workflows/acceptance.yml?query=branch%3Adevelop). Cross-process crash recovery and backed-up staging acceptance remain independent release gates. The dependency-ordered native fixture passed on the actual clone with 6 updates, 90 creates, 4,292 native values and 160 parent links, followed by transaction cleanup. In the local transactional check, one synthetic existing draft passed a signed native update, replay, restoration and protected-value verification. The actual clone contains the six existing services; its service-area and localized-service destinations currently have zero editable records. The platform roadmap records the remaining functional scope. [Platform register](FEATURE-PARITY.md)

## 0.3.0-alpha.4 development candidate

The packaged administration redesign passed the offline import regression suites and native WebKit fixtures for all six sections. WordPress controls its own sidebar, including folded and mobile layouts. The server-side importer, REST handlers, storage and recovery paths match alpha.3. Authenticated LocalWP verification and a backed-up staging import with native Pods read-back are still required for production sign-off. [Test evidence](TEST-RESULTS.md) · [Screenshots](UI-REDESIGN.md)

## 0.3.0-alpha.3 development candidate

The 20-file WordPress ZIP contains the Import / Update landing page, local CSV sample, destination chooser, visual and compact mappers, and row-level results. Browser tests exercised the six sections at three widths, including mapping a large schema by keyboard. Production qualification still requires a fresh activation, an authenticated local import with native Pods read-back and the staging acceptance run. [Test results and archive checksum](TEST-RESULTS.md)

## 0.3.0-alpha.2 development candidate

The updated workspace ships in a reproducible 21-file WordPress ZIP. All six screens passed Apple WebKit interaction tests at desktop, tablet and mobile widths. The screens were exercised with synthetic REST responses and installed WordPress runtime assets. The importer engine, REST handlers, journal and recovery source match the preceding candidate. Qualification still requires authenticated checks, activation and native Pods read-back on an authorized site. [Current test results](TEST-RESULTS.md)

## 0.3.0-alpha.1 development candidate

| Gate | Evidence |
| --- | --- |
| Installable artifact | WordPress plugin ZIP with 18 source-verified files and the supplied Redux emblems. Repeated build has the same SHA-256. |
| Responsive administration | 12 Apple WebKit runs across six screens at 1280px and 375px, plus 12 DOM runs. The fixture covers a 133-custom-field destination, blocked relationships, consent, stale reviews, interruption, reports and recovery. |
| Native navigation | The menu and hook implementations from the installed WordPress 7.2 source registered each screen and its assets in isolation. |
| Existing importer behavior | Parser, engine, validation and recovery tests passed with isolated storage. Full DB/PHP hook behavior, cross-process locking and persisted relationships need live verification. |
| Redux Labs LocalWP | Live access and checkout deployment require an authorized workspace with access to the site's plugin directory, HTTP and MySQL. Verify activation, authenticated navigation and native Pods read-back using synthetic content. |
| Staging and production | Production sign-off requires a successful authorized staging run. |

[Executed tests and compatibility](TEST-RESULTS.md) · [Audit and screenshots methodology](UI-REDESIGN.md) · [Staging sequence](ACCEPTANCE.md)

## Historical acceptance · 0.2.0-alpha.1

**Development artifact available. Production sign-off is pending.** Native WordPress integration, release-browser checks and the authorized staging import are pending. The archive installs through the standard WordPress ZIP layout. Installation and activation on the pinned stack still need an executed result.

| Acceptance item | Evidence and remaining work |
| --- | --- |
| Distribution | Reproducible 18-file ZIP, verified against source, with local assets and the original emblem. SHA-256 `5edacf1885e3b51948820a8ea6f09d4440911452703bf5d11cec588dcca45784`. |
| Multiple schemas and mapping | Offline synthetic case passed all 133 mappings and 96 records. Execute the group/field assertions against installed Pods. |
| Updates and data fidelity | Standalone tests cover scoped identity, unchanged values, blank behavior, protected data, stale values and duplicate protection. Verify all six original IDs, 160 relationship IDs, post bodies, Elementor metadata, thumbnails and real native values in WordPress. |
| Authorization and recovery | Standalone permission and state-machine checks passed. Execute real HTTP ownership/nonce checks and cross-process failure/restore exercises. New or partially written drafts require manual recovery. |
| Browser and accessibility | Both simulated REST modes passed in React DOM. Run the admin workflow at 1280px and 375px, keyboard acceptance and a manual screen-reader check. |
| Staging | Requires a backed-up, explicitly authorized staging clone and a one-record update verified before progressing to the full sequence. No production endpoint or live credential was used. |

The review can proceed on implementation, test coverage and packaging. Promotion depends on passing the recorded gates. [Test results](TEST-RESULTS.md) · [Prioritized backlog](ROADMAP.md) · [Staging acceptance sequence](ACCEPTANCE.md)

The 0.5.0-alpha.4 package reopened five pre-existing private staging history entries with their original destinations. Its update-only re-review of the approved population returned 5, 10 and 70 unchanged records, with no proposed writes or blocked rows.

The 0.5.0-alpha.5 archive reopened the same five histories and re-reviewed the five matched services, ten areas and seventy approved children on the private backup. All 85 outcomes were skips. The review reported zero blocked rows and proposed zero writes.

The 0.5.0-alpha.6 ZIP reopened five existing histories and again found all 85 approved staging records current. A read-only recovery review inspected all 88 historic receipts. The five old service update receipts require individual recovery, and none of the 88 qualified for automatic restore. Across these checks, digests of the complete posts, post metadata and Pods relationship tables matched their starting values. No client restore was executed.

The 0.5.0-alpha.7 archive repeated the five-history, 85-record import and 88-receipt recovery reviews. Complete posts, metadata and Pods relationship digests again matched across the run.

The 0.5.0-alpha.8 package repeated the five-history, 85-record and 88-receipt reviews on the same private backup. It proposed zero writes, and all three content-table digests matched.

The 0.5.0-alpha.9 archive returned the same 85 already-current staging records, opened the five historic imports and checked 88 historic receipts. The backed-up posts, metadata and Pods relationship tables again matched byte-for-byte digest inputs after the review.

Five separate frontend requests with alpha.9 installed resolved the approved service IDs. The private clone again verified 20 native Elementor dynamic values, 20 widget outputs and 15 rendered Yoast values. After rendering, all protected service columns, service metadata, standard content and Elementor template records and non-cache metadata matched their private baseline. The site owner subsequently confirmed the page templates have yet to be built.

The local alpha.11 and alpha.12 packages repeated the read-only, 85-record staging review, reopened five original imports and inspected 88 historic receipts. The backed-up posts, metadata and Pods relationships matched their pre-review digests. Alpha.12 also rendered all five matched service routes on the private clone. Twenty native Elementor field values, twenty widget outputs and fifteen Yoast outputs passed with the protected post and metadata baselines intact. The unmatched service and its ten source children remained excluded.

Alpha.13 repeated the read-only review of five matched services, ten areas and seventy matched children. The original five import definitions opened, and review of 88 historic receipts returned 83 manual cases and five conflicts. The post, post metadata and Pods relationship digests matched across the review. On the five matched routes, 20 Elementor dynamic values, 20 frontend widget values and 15 Yoast outputs passed. Protected content, metadata and template baselines matched after rendering. The unmatched service and its ten source children remained excluded.

Alpha.14 returned the same 85 already-current records and reopened all five private import definitions. Its 88-receipt review produced the same five conflicts and 83 manual cases. Posts, post metadata and Pods relationship digests matched throughout. Rendering the five matched routes again verified all 20 Elementor dynamic values, 20 widget values and 15 Yoast outputs, with the protected content baselines intact.
