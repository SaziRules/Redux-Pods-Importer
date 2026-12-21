# Test results

## 1.0.0 · 21 December 2026

On a fresh disposable WordPress 7.2 installation with Pods 3.3.9.2, Yoast 29.0, PHP 8.2.29 and SQLite starting without custom Pods, the clean-site `.pods.zip` package acceptance test created all three Pod definitions, imported all three record sets as drafts and passed the independent native read-back verification: **3 native Pod definitions, 28 groups, 133 fields, 85 drafts (5 services, 10 service areas, 70 localized area services), 4,645 matched exported record cells, 140 destination parent links verified across individual postmeta, packed Pods metadata and `wp_podsrel`, and 595 native Yoast metadata values**. Upload preview left the content-table digest unchanged.

The packaged 43-file `1.0.0` archive (`dist/redux-pods-importer-1.0.0.zip`, deterministic SHA-256 `3310413c153c00d1f032c93f515e6c62ce328e1ff47078aaa7f6917b4347e9de`) installed cleanly on a separate disposable WordPress 7.2 + Pods 3.3.9.2 + Yoast 29.0 + SQLite site and passed:

- **Lifecycle and admin isolation:** Activation without Pods, deactivation, reactivation with Pods and Yoast, 42 installed WordPress menu and site-scoped preference assertions, and 7 native admin notice-isolation renders.
- **Native constraints and validation fixes:** Scoped post-ID and unique-field matching, restricted-field rejection, 255-character UTF-8 length enforcement, native currency precision and Pods read-back, blank `boolean` clearing (`preserve_blank = false`) persisting `0` and passing post-write read-back, required checkbox `boolean` (`0` rejected at preflight while radio/dropdown `0` is accepted), blank/HTML-empty `post_title` update rejection at preflight before custom-field writes, and `trash` / `auto-draft` exclusion from `post_title` duplicate and relationship lookups.
- **Separate-process crash and recovery suite:** Coherent and split native relationship recovery, caught save-hook failure recovery, mixed update and rollback recovery, and all eight separate-process worker-termination, lock-contention/release, replay and journal-cleanup scenarios.
- **Standalone PHP, native Pods codecs and browser UI:** PHP 8.2.29 lint across all PHP files, Node 22.23.5 syntax checks on `assets/app.js` and `assets/wizard.js`, all nine standalone PHP and Pods 3.3.9.2 numeric codec suites (`sources.php`, `stream.php`, `structured.php`, `workbook.php`, `smoke.php`, `engine.php`, `recovery.php`, `check-fixture.php`, `native-numeric.php`), 12 JSDOM scenarios across pretty and plain REST URLs, and 18 Apple WebKit scenarios across 1280, 820 and 375 CSS pixels.

Pushing `develop` and `main` triggers the hosted GitHub Actions MariaDB 10.11 + WordPress 6.8.3 + Playwright Chromium + two-site package acceptance workflow (`.github/workflows/acceptance.yml`).

## Alpha.36 · streaming JSON record arrays

On WordPress 7.2, Pods 3.3.9.2 and SQLite, a 4,232,437-byte JSON array entered the importer through the ordinary upload handler and a 17-part transfer. Reopening the transfer after two parts resumed at the third. Both previews and full row comparisons agreed. The durable job completed after the source file was removed. The final native field retained the exact decimal token `12345678901234567890.0010`. Row rollback restored the original value and preserved the post body. Unexpected bytes after the final bracket prevented admission. A real five-page Pods Explorer JSON file larger than 4 MiB also round-tripped through the reader with every post ID and text fingerprint intact.

The installed WP-CLI binary reviewed a 61,908,893-byte array with 20,000 filtered records under a 128 MiB PHP memory limit. This measurement covers parsing and read-only review. Codec regressions covered every block split of a UTF-8 fixture with escaped quotes, backslashes, delimiters within strings and a BOM. Limits apply to input bytes, individual record size, record count and cell count.

In WebKit with a native WordPress request bridge, a records array used two verified upload parts. A separate native Pods JSON object above 256 KiB used definition preview and created its two empty Pods. Responsive fixtures at 375, 820 and 1280 pixels exercised the native definition size limit and multipart selection. A WordPress HTTP transport fixture checked large JSON arrays from configured feeds, alongside the existing JSON Lines, digest, site size and rollback tests. The 1,005-row JSON Lines job also completed after source removal, and the upload finalizer recovered after a worker was killed. WebKit passed all six workspace screens at the three tested widths. Hosted MariaDB, Chromium and live HTTPS provider qualification remain open.

## Alpha.35 · resumed validation

On an independent WordPress 7.2 installation with Pods 3.3.9.2, Yoast 29.0 and a file-backed SQLite database, a PHP REST worker was killed after returning a checkpoint for row 50 of 1,005. A second request returned the remaining 955 comparisons. The combined rows and final approval matched uninterrupted validation. Two other tests covered a duplicate identity spanning an inline-source checkpoint and a lost summary after its last row.

A changed retained field, changed mapping options, another owner, an altered proof and an out-of-range cursor each failed. A change after the checkpoint appeared in the new comparison and invalidated the earlier approval. The checkpoint could not authorize execution. These reviews left the content and private work table counts unchanged. Final approval staged all 1,005 rows, and the first confirmed update preserved the original post body. The existing native regression also completed its 106-row background import.

In native WordPress admin with a local authenticated WebKit request bridge, the first stream stopped after 27 of 52 rows. The wizard retained 25, discarded the unconfirmed tail, resumed at source row 27 and reached the separate approval screen. No job was staged. Responsive fixtures at 375, 820 and 1280 pixels verified a malformed resumed sequence, fresh validation and the last-page field differences after recovery. The hosted MariaDB and Chromium run remains open.

## Alpha.34 · upload a native Pods definitions file

Two WordPress 7.2 installations with Pods 3.3.9.2 and separate SQLite databases exercised a JSON file produced by the installed Pods Migrate Packages exporter. Redux previewed two missing Pods, including a required field, unused fields and a relationship. After confirmation a fresh native export matched the source definitions. The receiving site contained zero records of either post type. The fixture also covered standard JSON records, a UTF-8 BOM and whitespace, mixed site settings, conflicting definitions and repeat confirmation.

WebKit uploaded the standalone Miracle Plumbing definition document to a private WordPress installation missing those Pods, reviewed the field counts, confirmed creation and returned to file selection. Three fresh native exports reproduced all 133 fields and 28 groups. The test created zero client records. WebKit also passed schema-only preview, confirmation and return to upload at 375, 820 and 1280 pixels. The combined ZIP media, recovery and rollback regression passed on the installed alpha.34 archive. The approved definition scopes and open hosted gate are recorded in the [parity register](FEATURE-PARITY.md).

## Alpha.33 · native schema recreation and packaged media

A private History package from the LocalWP export recreated all three Miracle Plumbing definitions in an isolated WordPress 7.2 database with Pods 3.3.9.2. A fresh process exported the new definitions through the native Pods migration API and compared the complete structures after removing site-local object IDs and the Pods migration flag. Services had 47 fields across ten groups, service areas had 41 across eight, and area services had 45 across ten. The check created zero records in these three post types. The separate previews of all three History packages preserved the destination content-table digest.

Two WordPress 7.2 sites with independent SQLite databases transferred a synthetic Pod, one record and three PNG originals across four file references. The receiving site reused an identical attachment and preserved a same-name file with different bytes. One image spanned three private chunks. The receiver resumed a partial file and recovered after a PHP worker was killed immediately after native attachment insertion. The same cursor returned the prior acknowledgment. The test checked refusal of a changed ZIP member, a changed parent after review, missing consent and a second administrator’s token.

Independent native reads checked the cover, gallery order, generated metadata and file digests. A subsequent gallery update and rollback restored the ordered IDs across all three configured Pods relationship stores, with the featured image, Elementor metadata and original bytes preserved. A second export reproduced the same portable file identities. Renaming a restored attachment retained its identity on a later review.

In WebKit, a fresh destination with no custom Pods received the ZIP, created the two file fields, added all three files under the selected parent, validated the record and saved the draft through 13 native WordPress REST dispatches using a local authenticated bridge. Independent reads checked the files and record. WebKit fixtures also passed at 375, 820 and 1280 pixels. A version 1 archive independently restored 133 fields and two related records on a fresh installation. The alpha.33 hosted MariaDB and Chromium run remains open.

## Alpha.32 · circular package relationships

Two independent WordPress 7.2 installations with Pods 3.3.9.2 and disk-backed SQLite exercised a package of three records in two custom post types. It contained four links, including a required cross-Pod reference and a pair of records pointing at one another within the same Pod. The native Pods `__current__` target was resolved on the destination. A signed review blocked missing records, a create-capable relationship pass and an unrelated field assignment. After the record and relationship passes, a fresh WordPress process verified every link through Pods and all three configured relationship storage representations. Rolling back one receipt cleared its two newly applied links and retained the other record links, a separate metadata value and the draft.

In WebKit with an authenticated local request bridge, the operator uploaded a package, reused compatible definitions, imported both record sets, then reviewed and applied the deferred links. All four links resolved to the new WordPress IDs. Independent reads found source IDs 18, 19 and 20 and destination IDs 22, 23 and 24. WebKit UI fixtures exercised the relationship selection and its signed-review request at 375, 820 and 1280 pixels.

A 1,002-row package placed its first self-reference in the final row. The source used disk-backed staging, identified the deferred field and retained it in an independent review. An alpha.31 history download recreated 133 fields and linked a child to its parent on a fresh installation. The three existing Miracle Plumbing packages were previewed from the read-only LocalWP export on the disposable installation. The child package offered six services and ten areas before its 80 children. All three had zero deferred fields and the preview preserved the content-table digest. No client site received test writes. Hosted MariaDB and Chromium execution of the added gate remains open.

## Alpha.31 · restore missing Pods from an import

A completed import on a disposable WordPress 7.2 installation supplied a real ZIP through its authenticated admin download action. In WebKit, the operator uploaded those same bytes to a second WordPress installation with no custom Pods. The preview listed 45, 47 and 41 fields. Confirmation created all three Pods and 28 groups. The operator imported the parent, returned to the package and imported the child with ordinary signed validation. Independent SQLite reads found source parent/child IDs 403/404 and destination IDs 168/169. The child pointed to 168 and its stored HTML and accented text matched the source. The browser used a local request bridge, native WordPress dispatch and two separate databases. Responsive History fixtures covered 375, 820 and 1280 pixels.

A separate native test checked upload without content writes, owner isolation, mandatory confirmation, repeated preparation and independent record-review sessions. Altered record bytes and a conflicting installed definition were rejected. The download did not change source content.

The three Miracle Plumbing imports were read from the read-only replica of the post-import LocalWP export. The service package held six records and 47 fields. The area package held ten records and 41 fields. The child package held 80 child records, ten referenced areas and six referenced services, with 133 native field definitions in total. An isolated WordPress destination created the client schemas and opened the data sets for mapping. Fields designated for manual selection, including canonical URLs, retained that requirement. This client check stopped at record mapping. The client site received no writes. The pinned Compose runner now provisions a second, empty MariaDB-backed WordPress site and transfers a synthetic package through the authenticated upload workflow. Hosted execution of this gate and Chromium qualification of this candidate remain open.

## Alpha.30 · large connected sources

The installed ZIP on disposable WordPress 7.2 and SQLite processed a 4.25 MB JSON Lines source delivered by the WordPress fixture HTTP transport. A changed source required a new signed review. The site byte limit and smaller structured-file limit were enforced. After both sources expired, the queued import completed from the approved plan and a row rollback restored the original field. History retained the original SHA-256 and connection ID. The fixture also exercised a small JSON feed and temporary file cleanup. Release qualification still requires a real HTTPS transfer.

## Alpha.29 · workspace startup and history actions

The WordPress 7.2 admin shell rendered one centered emblem and a screen-reader status before the application mounted. WebKit measured the mark at 1280, 820 and 375 pixels and verified that React removed the startup indicator. The WordPress menu harness passed all 42 assertions. The history fixtures exercised four ordered actions, the focus labels, the mobile hit areas, CSV download, preview, editing and deletion confirmation. On the installed ZIP in a disposable WordPress admin, WebKit downloaded a selected completed import directly from its row. All five CSV receipts matched the authenticated WordPress responses, and the workflow used only history reads. The 40-file ZIP has SHA-256 `d3b87ec489f4f02c4be73e33ca20390b16985333d0892338dca4e59b69ca330b`.

## Alpha.28 · draft rollback across WordPress versions

The alpha.27 hosted run on WordPress 6.8.3 and MariaDB stopped in the receipt audit after the draft Trash request returned HTTP 409. Chromium did not start. The verifier called a slug function introduced in WordPress 7.2. WordPress 6.8.3 uses `_truncate_post_slug()` when it builds the native Trash slug. Alpha.28 selects the function available in core. The recovery regression exercises an encoded character crossing the 191-byte boundary and changes the saved desired slug between the native Trash operation and the owner's verification. [Alpha.27 hosted run](https://github.com/SaziRules/Redux-Pods-Importer/actions/runs/49872408177)

The installed 40-file ZIP passed the read-only receipt audit, including updated-field restoration and draft Trash, on disposable WordPress 7.2 with Pods, Yoast and SQLite. Its SHA-256 is `b69623164a24da560eccc71be785eb925d1b3d29e61adf966ec8d1f12d3b7ad4`.

The extended draft rollback test on the installed alpha.28 ZIP also passed. It checked two terminated workers, prevented verification of a changed desired slug, verified the original truncated Unicode slug and preserved the outgoing relationship of a trashed child.

## Alpha.27 · resumable browser transfers

On disposable WordPress 7.2 with Pods 3.3.9.2, Yoast 29.0 and SQLite, independent authenticated REST requests resumed a CSV after a missing acknowledgment. Out-of-order parts, changed bytes and an unrelated administrator were rejected. A second file with the same name and byte count received its own handle. A forced process termination after the lease was saved and before the preview was published recovered on replay. Independent edit leases shared the data. Changing the last stored part rejected approval. The confirmed background update completed after removal of the input and preserved the original post body. JSON Lines tests included a split UTF-8 character, changed key order and a final line without a newline. A malformed final line released its allocated storage.

The WordPress admin in WebKit resumed at part three after losing the second acknowledgment. All 17 parts of a file larger than 4 MiB were sent once. Across 25 authenticated dispatches the operator reviewed five rows and started the background job. A separate WordPress worker verified the original post ID, slug, body and updated accented field. A second run terminated the browser process after part two. A fresh browser reselected the original file and finished the transfer with 17 sends and 26 authenticated dispatches end to end. Both runs used a local request bridge. Both Web Crypto and the local HTTP fallback matched independent SHA-256 calculations at ten lengths. Import fixtures passed at 375, 820 and 1280 pixels. The 40-file ZIP has SHA-256 `8a5707055f3999cae40b60667a188ada3b8c01cc109c5bbd8efc5d9898fed1ab`. Hosted Chromium and MariaDB acceptance remain outstanding.

The release runner now checks the original 96-record fixture immediately after its import, before additional transfer tests create their own records in the same Pod.

## 0.5.0-alpha.26 large browser sources

The full 37-stage suite passed on a fresh WordPress 7.2 installation with PHP 8.2.29, SQLite, Pods 3.3.9.2 and Yoast 29.0. All 39 installed plugin files matched the packaged ZIP byte for byte. The runner checked the original 96-record population immediately after import, before the independent review and large-upload fixtures added records. A fresh WordPress process verified 4,292 native field values, including all 160 parent relationships. The queue, whole-import rollback, interrupted draft creation, retained queue continuation and row-preparation crash tests all passed. This result applies to alpha.26 on SQLite. The alpha.27 transfer results and outstanding hosted checks are recorded above.

The installed ZIP on WordPress 7.2, Pods 3.3.9.2, Yoast 29.0 and SQLite accepted a 1,005-row CSV in 16 private blocks. A second administrator could not read it. Changing the last block invalidated review and approval, removed the partial work reservation and preserved content. Restoring the block allowed approval. The complete 1,005-row background job ran after the last upload lease closed. Native reads verified the final accented field and the original post body.

A 4,250,200-byte flat JSON Lines file verified bounded samples, complete UTF-8 field read-back, independent editor leases, rejection at the per-owner allowance, cleanup after a malformed final record, and enforcement of the WordPress upload limit. A separate WordPress admin/WebKit run selected a CSV larger than 4 MiB, reviewed five rows, requested a background run, then read back the existing post ID, slug, body and updated field after the worker completed. The browser used six authenticated dispatches with a local file bridge. This run exercised the shipping ingestion code. Apache multipart and current-release MariaDB/Chromium qualification remain outstanding. WebKit fixtures exercised format-specific file selection and effective CSV limits on the status screen at 1280, 820 and 375 pixels.

The native TSV regression read back the last record of a 20,000-row file. A 20,001st row and a 500,200-cell delimited file were rejected with zero retained blocks. Expired upload blocks were also released after deletion of the test uploader’s WordPress account. The 39-file ZIP has SHA-256 `8449790486b9feb330525fb19af31f4355320711294d0ccadd4fc67778c24891`.

The installed candidate also passed the existing native CLI tests for 1,005-row delimited text and 1,005-row NDJSON, including source removal after admission and native read-back. On the query-only LocalWP export, the new browser reader loaded the original area-services CSV using the historical mapping. Both review transports agreed on 4,063 comparisons across 80 current records. The database hash was identical afterward.

## Alpha.25 · streamed browser validation

The native WordPress REST server delivered 106 ordered validation records and the same final approval as ordinary JSON. No content or importer work rows changed during preview. A stale update in the final record invalidated approval and cleaned up partially staged batches. A fresh review admitted the 106 immutable rows, which completed on WordPress and SQLite. The test verified single-line text normalization and the protected body.

A separate 240-record native review returned identical field comparisons and signatures using both transports. Its streamed response was 21,171,353 bytes. Peak PHP memory was 80,216,064 bytes for streaming and 113,967,104 bytes for the ordinary JSON response. WebKit fixtures rejected missing summaries and duplicate ordinals, handled UTF-8 split across byte chunks and reopened the final row’s comparison through the warnings filter at three viewport widths.

The installed ZIP also passed a native WordPress admin run in WebKit. The browser opened a 27-row saved import, reviewed a comparison on the last page and executed the reviewed revision through 34 authenticated REST dispatches. A separate WordPress process verified the original ID and body and the accented field value. The ZIP contains 38 files and has SHA-256 `90940dd8392f72152ecf0fdc7d6a157def11be408b2f74f79fb3b63478acd006`.

The private, query-only LocalWP copy reproduced the historical mapping on the original 80-row localized-services CSV. Both transports returned identical results across 4,063 mapped field comparisons, with all rows unchanged and zero blocked rows. The database SHA-256 remained identical.

## Alpha.24 · whole-import rollback

The complete 35-stage fresh WordPress 7.2 and SQLite run passed on the alpha.24 distribution. It included native export, media, whole-import rollback, forced process termination, draft recovery, continuation of the retained queue, and interruption during preparation.

On disposable WordPress 7.2 with Pods 3.3.9.2, Yoast 29.0 and SQLite, an import of 28 source rows spanned two review windows. Tests exercised reverse restoration, an intervening editor change, explicit live and Trash consent, another owner's access, cancellation and delayed retries. A separate PHP worker died during a native save. The following worker stopped at its durable intent. Another process verified the original mapped value before the remaining rows were reviewed and restored. The original body and both editors’ changes survived.

The packaged History screen passed WebKit fixtures at 375, 820 and 1280 pixels. An independent native WordPress admin run queued a live restoration and a draft Trash operation through seven authenticated REST dispatches. After the browser closed, cron verified both receipts and the protected body. The final 38-file ZIP has SHA-256 `579b94340c69094b4aed0c45d18d32e5d757b4710baf598ffd0d94a760868bcc`.

A query-only copy of the actual LocalWP database returned 96 review outcomes. Five updates were eligible with live consent. The 91 created drafts lacked the original creation fingerprints required for automated Trash. The database SHA-256 was identical after reviewing the three imports.

## Alpha.23 · crash recovery for native relationships

Two WordPress 7.2 workers were killed during real Pods 3.3.9.2 saves on a disposable SQLite database. After all stores contained the new parent, the owner could restore the original parent. A fresh process verified all three representations and the protected body. When the worker died after Pods deleted individual ID metadata, the review identified a conflict and refused to write. Additional checks covered a duplicate starting value, a stale approval and a legacy snapshot without the original physical evidence. Standalone engine and recovery checks passed on PHP 8.2.29. On the installed ZIP, native regression tests also passed for gallery selection order, file bytes, attachment parents and featured images, receipt auditing, unavailable targets, exact currency restoration and absent or empty metadata.

On a write-blocked copy of the actual post-import LocalWP database, native preflight resolved 160 original CSV parent slugs for all 80 localized services. The IDs and all 480 storage comparisons matched. All 80 rows required zero updates. The database SHA-256 was identical afterward. The 37-file ZIP has SHA-256 `70a67b6000ab8b65cb4dc76caa168b76fd7a68f8fe554785c40f61154fc418a1`.

## Alpha.22 · physical relationship verification

Disposable WordPress 7.2 with Pods 3.3.9.2, Yoast 29.0 and SQLite exercised repeated ID metadata, the packed selection, and the Pods relationship table. Native reads detected a duplicate metadata entry, a conflicting packed parent and a selection changed by a table-only Pods save. Tests checked metadata-only, table-only and unavailable storage modes, and the order of single and multi-file selections. The read-only audit on the LocalWP database copy independently confirmed all 480 storage comparisons across 160 parent links. The original database hash and the preceding 96 receipt outcomes agreed. The 37-file ZIP has SHA-256 `302ea31ba8b92aa8791b5684671688c18f5fe7e535af70cbfcfd11dfbbff7a20`.

## Alpha.21 · exports scoped to an import run

The final alpha.21 ZIP passed all 34 stages of a fresh WordPress and SQLite installation. The installed ZIP passed a native WordPress 7.2 and SQLite export with saved filters, an empty first page, mixed created and updated receipts, original source ordering, rollback between pages, changed identity, cross-owner access and deleted history. Tests also covered a stopped historical journal with inline receipts and refused an incomplete legacy window. The existing five-format export regression passed.

Real WP-CLI scanned a retained 1,005-receipt import from an older installation under a 128 MiB PHP limit and exported the sole created record. A WebKit admin run selected one import, saved and reapplied the selection, and downloaded its record through seven authenticated WordPress REST dispatches. Explorer fixtures passed at 375, 820 and 1280 pixels. The 36-file ZIP has SHA-256 `72e5a808da1f91ba35bb7f21b1910adb69e1f9832aedccf9c580b86cb6ff23ca`.

## Alpha.20 · recovery of native save failures

A native WordPress save hook on a disposable published record failed after the Pods and title writes and before the Yoast write. The importer recorded the error and stopped. The test killed recovery after the first restored native field and again after the last content write. The original error message, cursor, single receipt, GUID, dates, body and unrelated Elementor fixture survived. An independent receipt audit matched the original mapped fields. The same native scenarios for interrupted imports and rollbacks also passed. The database was SQLite with WordPress 7.2, Pods 3.3.9.2 and Yoast 29.0.

The final alpha.20 ZIP passed all 33 stages of a fresh WordPress and SQLite installation. The package also passed a native WebKit admin run through eight authenticated WordPress REST dispatches. A separate process verified the original error and recovered field values. History fixtures also covered live consent and the restored error at 375, 820 and 1280 pixels. ZIP SHA-256 is `b618ab43f8b85e7bf84c23cd1a55790f1c00c4c7656c9ee29fb48d6ac65c68fe`.

## Alpha.19 · interrupted field recovery

The 36-file ZIP installed on disposable WordPress 7.2 with SQLite, Pods 3.3.9.2 and Yoast 29.0. Two native scenarios killed PHP processes during an existing published update, its recovery, or rollback, including after the final content write and before the journal commit. The tests checked owner isolation, live consent, stale approvals, editor conflicts, original GUID and dates, body, Elementor fixture metadata, pending suffix, idempotent receipts and independent read-back. Receipt finalization after the last content write preserved the full content-table digest. ZIP SHA-256 is `086c4bb9b82c1ebd1978206330399307e7b5acf0fbe59c6fb9074ac1726a59a3`.

The final alpha.19 ZIP also passed all 33 stages of a fresh WordPress and SQLite installation. The installed assets passed History fixtures in WebKit at 375, 820 and 1280 pixels. A separate native WordPress admin render drove the field comparison and confirmation through eight authenticated REST dispatches in WebKit. Another WordPress process verified the terminal receipt, native fields and protected body. The pinned MariaDB and Chromium matrix last passed at alpha.9.

## Alpha.18 · read-only receipt verification

The final 35-file distribution passed all 33 stages on a freshly installed WordPress 7.2 and SQLite database. Native read-back verified 4,292 values including 160 parent relationships across 96 synthetic posts. The suite covered installation, admin notices, schema and mapping, process termination, queue continuation, exact typed restoration, protected identity, large delimited and JSON Lines jobs, exports, presets, existing media, remote-source fixtures, import editing, scheduling and receipt audits. ZIP SHA-256 is `722955caf24d592ce70f735172b20d31da50714b5866fd02289f83cb3191cebe`. The current candidate has a separate native WebKit History test. The pinned MariaDB and authenticated Chromium gate remains at alpha.9.

Installed the package on disposable WordPress 7.2, PHP 8.2.29, Pods 3.3.9.2 and Yoast 29.0 with SQLite. Separate WordPress processes checked paging, administrator ownership, unchanged content and journal digests, native value and storage drift, a trashed relationship target, a restored update, a trashed creation and missing legacy storage evidence. A fresh audit detected a reference that the native Pods getter hid after its target was trashed.

The WP-CLI binary also audited all 96 real receipts on a separate write-blocked restoration of the current LocalWP export. It reproduced the independent native checks for 4,843 saved field values, five stale published SEO indexes and ten legacy snapshots with changed schema signatures and no physical baseline. Strict mode returned the expected pass or failure separately for each of the three imports. On the installed alpha.18 ZIP, the native WordPress admin and WebKit repeated the History icon workflow through 17 authenticated REST dispatches. The check preserved the original post body and ID across edit, reviewed execution and history deletion. The complete source-cell and unrelated-content comparisons remain in the private operator report. No client data is included in the package or committed fixtures.

## Alpha.17 · streaming JSON Lines

On WordPress 7.2, Pods 3.3.9.2, PHP 8.2.29 and a disposable SQLite database, the installed ZIP reviewed 1,005 records above 4 MiB. The fixture rejected a changed final record during queue admission, verified that no executable job or content survived the failure, restored the source, queued the approved rows and deleted the file. The final receipt identified the new WordPress draft and Pods preserved the exact long decimal text. A separate WP-CLI binary run consumed a 61,797,780-byte JSON Lines file with 20,000 filtered rows under a 128 MiB PHP memory limit. This separately measures read-only parser and review capacity. Codec tests cover reordered fields, BOM, empty lines, malformed UTF-8, source/row/cell limits and incomplete or inconsistent records. On the installed alpha.17 ZIP, WebKit exercised the History icon actions, mapping edit, signed review, execution and history deletion through 17 authenticated REST dispatches. The original body and ID and the revised import lineage passed native checks.

## Alpha.16 · recovery before the first content write

On WordPress 7.2, PHP 8.2.29 and a separate SQLite database, four forced worker terminations covered both sides of the initial recovery-snapshot save. Alpha.14 reproduced a false interruption before any content API ran. Alpha.16 kept the prior cursor, single receipt, queue and native content intact. A fresh process completed the unchanged row exactly once. A separately edited row stopped with an error and retained the editor’s value. History removed the abandoned snapshot. The test used the installed distribution and independent WordPress processes.

## Alpha.15 · native identity and published SEO

WordPress 7.2, PHP 8.2.29, Pods 3.3.9.2 and Yoast 29.0 on a disposable SQLite database reproduced raw GUID changes with the alpha.14 package. The new shared identity guard passed published and floating-draft updates and rollback, preserving dates, native permalinks, bodies and a separate page’s stored Elementor fixture. With Yoast indexing disabled, the receipt check identified stale metadata and the refresh refused to override site policy. With indexing enabled, targeted refresh passed post-row and full metadata preservation. Tests also cover the wrong post type, unauthorized access and stale review signatures. The earlier alpha.14 completed its full fresh WordPress and SQLite suite. The final alpha.16 and alpha.17 packages subsequently passed fresh native suites of 31 and 32 stages respectively. The current candidate’s MariaDB and Chromium run remains open. Site-level placement checks await the page templates.

## 0.4.0-alpha.1 · 11 December 2026

[Current packaged acceptance runs on develop](https://github.com/SaziRules/Redux-Pods-Importer/actions/workflows/acceptance.yml?query=branch%3Adevelop). A green run includes a fresh ZIP installation, native REST writes, separate-process read-back, desktop and mobile Chromium imports, and report downloads. The successful job publishes the tested ZIP.

The operator ran the clone probe in the Redux Labs Site Shell, inside a read-only database transaction on WordPress 7.2 with Pods 3.3.9.2 and the actual 0.4.0-alpha.1 plugin. The following are observed counts from the local site.

| Destination | Fields configured / exposed / supported | Groups | Editable records | Native scalar reads | Update-only ID matches | Blocked rows |
| --- | --- | ---: | ---: | ---: | ---: | ---: |
| Service | 47 / 47 / 47 | 10 | 6 | 282 | 6 | 0 |
| Service area | 41 / 41 / 41 | 8 | 0 | 0 | 0 | 0 |
| Localized service | 45 / 45 / 45 | 10 | 0 | 0 | 0 | 0 |

At baseline there were no existing child relations to verify. The subsequent transactional dependency run below exercised those relations on synthetic records. The first probe printed these counts and then exited with an error because it assumed each destination was populated. The corrected probe accepts an empty destination and still fails on invalid targets, blocked reviews or identity mismatches. The six service rows were reviewed for a synthetic title change; the probe did not stage or execute that change.

| Environment | Executed checks |
| --- | --- |
| Local PHP 8.2.29 | 18 parser/mapping checks, 8 source-format checks including real ZIPs, 33 engine checks and 52 review/recovery checks passed. The bulk fixture mapped 133 fields across 28 groups, 96 synthetic records and 160 parent references. |
| Installed Pods codecs | 24 additional native number/currency checks passed using Pods 3.3.9.2 code, including decimal rounding, locale changes, disabled encoders and stale schema. The 57 lines from this runner include the 33 engine checks already counted above. Storage in this runner is in memory. |
| Three-schema native dependency run on Redux Labs | Verified 6 updates to seeded synthetic existing drafts with the same IDs, followed by 10 new area drafts and 80 new localized drafts. Read back **4,292 native field values including all 160 parent IDs**; the CSV identified parents by slug. Seeded body, Elementor and unrelated metadata survived the updates. The local transaction ended with zero fixture posts. This exercises the installed site's real schemas and SQL connection with synthetic inputs. |
| Native write and recovery on Redux Labs | Using an InnoDB transaction, the Site Shell seeded one synthetic draft and a real Pods text value. The REST dispatcher reviewed with zero INSERT/UPDATE/DELETE/REPLACE statements, checked the review signature, wrote and read back the new value, replayed the cursor and restored the previous value. The draft ID, slug, status, body, Elementor fixture and unrelated meta stayed intact. Transaction rollback left zero matching posts. This is same-connection native evidence. |
| Signed-in Chrome on Redux Labs | The operator ran the browser harness against the installed plugin. Discovered 3 Pods, got HTTP 403 with an invalid nonce, uploaded 1 synthetic TSV row and received 1 expected update-only skip from the read-only review. The source was discarded. The same browser opened the installed Ultimate CSV Importer Free source screen. |
| Installed WordPress admin code | 36 isolated native menu and preference assertions passed. |
| Browser fixtures | 12 DOM cases across plain and pretty REST roots and 18 Apple WebKit cases at 1280, 820 and 375 px passed. Covered TSV selection, typed mapping file download/load, explicit exclusion, wrong Pod, incompatible type, missing source, fresh validation and execution/recovery workflows using generated responses. |
| Syntax and distribution | 30 PHP and 8 JavaScript files passed syntax checks. Two independent builds each verified the same 21 bundled files. SHA-256 `96bbdd9e5a9834e4269f385a9057f4328e364ed3123f7a7c58d281e3a16d5115`. WordPress serves the versioned JS/CSS directly. |

The isolated CI suite now covers a genuine multipart archive and TSV, signed approval, duplicate target IDs, native currency precision/read-back, post preservation, relationships and rollback. Docker Compose was unavailable on the development host. The [first GitHub run](https://github.com/SaziRules/Redux-Pods-Importer/actions/runs/48884413409) installed the actual ZIP on WordPress 6.8.3, PHP 8.2.29, Pods 3.3.9.2, Yoast 25.8 and MariaDB 10.11. It passed activation without Pods, reactivation with Pods and Yoast, authorized HTTP execution, update/create, bounded rollback, and separate-process read-back of all 4,292 values including 160 parent IDs. Chromium failed to obtain the admin configuration on its first navigation. The disposable browser now signs in through the WordPress form and resolves native menu URLs against the admin page. The [second CI run](https://github.com/SaziRules/Redux-Pods-Importer/actions/runs/48885168412) completed the entire desktop Chromium import and report. The narrow viewport checked visibility immediately after clicking the toolbar toggle and failed before entering the wizard. The [third run](https://github.com/SaziRules/Redux-Pods-Importer/actions/runs/48885763838) confirmed the native open state but timed out on the height of its wrapper. Core positions the mobile menu list absolutely. The check now waits for the visible menu list and uses its actual Import link. [Native suite](../tests/integration/README.md)

## 0.3.0-alpha.4 · 11 December 2026

| Check | Result |
| --- | --- |
| Layout and interaction | 18 native WebKit section/viewport scenarios across 1280, 820 and 375 CSS pixels. Checked sidebar visibility and separation, folded desktop and mobile drawer states, current-page indication, keyboard focus, page width and the shared gradient. |
| Import regression | 12 DOM section/routing scenarios passed with installed WordPress scripts and synthetic REST responses. Covered a 133-field Pod, both mapping views, validation, confirmation, row execution receipts, retry and recovery. |
| PHP and fixtures | Passed 18 parser/mapping, 30 engine, 49 recovery and 36 WordPress menu/preference assertions. The synthetic fixture covered 28 groups, 133 fields, 96 records and 160 parent references. Syntax checks passed for 25 PHP and seven JavaScript files. |
| Packaging | Two byte-identical builds. The 21-file archive includes the approved emblems, font and local hero illustration. SHA-256 `f0e61a265f1c9283955f697b1e72e2d702fc5b8942e8db5c9e8d0ad4bc96f97b`. |

The WebKit run rendered the shipping plugin against synthetic records and representative native menu markup styled by the installed WordPress distribution. Both the Redux Labs hostname and its configured local Nginx endpoint were unreachable from this session. Authenticated live checks, actual activation, database read-back and staging qualification remain open. [Reviewed screens](UI-REDESIGN.md)

## 0.3.0-alpha.3 · 11 December 2026

| Check | Result |
| --- | --- |
| Upload and mapping | 12 DOM cases covered both REST URL formats across six sections. The import scenarios exercised a downloadable example, the Easy and Advanced delimiter controls, a ten-Pod destination chooser and a schema with 133 custom fields. Visual and compact mapping shared assignments. |
| Browser | 18 native Apple WebKit cases covered 1280, 820 and 375 CSS pixels. Tested file preview, drag and keyboard assignment, navigation and focus, published-record approval, interrupted execution, retry, per-row receipts and report downloads. 51 screenshots use synthetic records and responses. |
| PHP | PHP 8.2.29 passed 18 parser/mapping, 30 engine and 49 validation/recovery checks. The installed WordPress menu code passed 36 registration and preference assertions. The offline fixture validated 28 groups, 133 fields, 96 records and 160 parent references. |
| Distribution | 25 PHP files and seven JavaScript files passed syntax checks. Two independent builds produced identical 20-file plugin ZIPs. SHA-256 `81dd6dac6b5d43232c0e254b88490c2589d5051783b26be5e951d539531fd111`. |

The browser used the Redux Labs installation’s WordPress assets with fixture REST responses. The separate Chrome run stopped at browser launch (SIGABRT). The local HTTP endpoint could not be reached from this session. Authenticated activation, writes and relationship read-back through the native Pods API still require a local integration run. [Reproduce the browser checks](../tests/ui/README.md)

## 0.3.0-alpha.2 · 11 December 2026

| Check | Result |
| --- | --- |
| Interface | 12 DOM section/routing cases and 18 native Apple WebKit section/viewport cases passed with WordPress runtime assets and synthetic REST. Browser sizes were 1280, 820 and 375 pixels. Coverage included a 133-custom-field Pod, field mapping, consent, stale reviews, interrupted execution, retry, report downloads, settings persistence and recovery. |
| Rendering | Verified the self-hosted Geist font and dashboard artwork load. Mobile layout assertions cover the primary action, masthead, keyboard focus, pinned mapping headers and horizontal table scrolling. The capture set contains 42 PNGs. |
| Importer | PHP 8.2.29 passed 18 parser/mapping, 30 engine, 49 recovery/validation and 35 admin registration/preference assertions. The offline CSV fixture covered 28 groups, 133 fields, 96 records and 160 parent references. |
| Distribution | All 25 PHP and 7 JavaScript source/test files passed syntax checks. Two builds of the 21-file ZIP were byte-identical. Packaged PHP and JavaScript passed syntax checks, and the original emblems matched the prior version. SHA-256 `262e0b95d7b8dc9165284fac04509402e3f45c3d7dea09a08e72ccf4c20ae1d7`. |

Browser runs used generated records and the WordPress installation's static assets. Activation, authenticated live requests and native database read-back remain open qualification gates. [Browser test instructions](../tests/ui/README.md)

## 0.3.0-alpha.1 · 11 December 2026

| Check | Executed result |
| --- | --- |
| PHP 8.2.29 | 25 runtime and test files passed syntax checks. 18 parser/mapping, 30 engine and 49 recovery/validation assertions passed with isolated storage. Covered read-only validation, input/record changes after review, consent, blocked rows and retry safety. |
| WordPress menu | The installed Redux Labs WordPress 7.2 menu and hook implementations passed 35 assertions with isolated user options and enqueue callbacks. Covered all six screen hooks, a single render per page, the two distinct Redux emblems, asset scope, permission guard and account settings. No site bootstrap or database connection was used. |
| Schema fixtures | The CSV round trip found 28 groups, 133 fields, 96 records and 160 parent slugs across three synthetic schemas. |
| React DOM | The shipping scripts passed 12 section/routing cases with the WordPress runtime from Redux Labs. Both plain and pretty REST roots were exercised. |
| Apple WebKit | All six screens passed at 1280px and 375px using 133 custom fields in a single synthetic destination. Checked mapping filters and scroll, focus, invalid relationships, stale reviews, interrupted progress, retry, report, saved settings and recovery controls. 28 PNGs capture the plugin content area with fixture responses. |
| Packaging | Two builds produced byte-identical 18-file archives. Source comparison and ZIP integrity checks passed. SHA-256 `df709ce6a359939e4a3711effe8455d2a43c57f33d56e41ff75d85b32edfda4e`. |

**LocalWP qualification is open.** The installed source reported WordPress 7.2, Pods 3.3.9.2 and Yoast 29.0. HTTP access to the Redux Labs site was denied by this workspace. Chrome exited before page load. The WebKit runs used synthetic REST responses. Authenticated admin rendering, plugin activation, actual Pods writes and a staging-site run still require recorded results. Screen-reader use and Windows/Android browser layout remain unverified.

The installer and static assets have no frontend build requirement. See the [browser test commands](../tests/ui/README.md) for fixture and authenticated LocalWP runs.

## Historical results · 0.2.0-alpha.1

Executed on 11 December 2026 from the integrated source and its generated ZIP. The previous release’s supplied test log remains in `TEST-RESULTS.txt`.

| Check executed | Result |
| --- | --- |
| PHP 8.1.22 CLI lint | All runtime and test PHP files passed. The PHP files extracted from the ZIP also passed. |
| PHP parser and mapping smoke suite | 18 passed, including BOM before a quoted header, multiline rich text, malformed quoting, ambiguous mapping and the 1,000-row limit. |
| Isolated engine contract suite | 30 passed. In-memory WordPress/Pods adapters exercised scoped identities, collisions, defaults, consent, changed values, read-back failures, protected content, partial drafts, required fields and relationship restrictions. |
| Recovery state-machine suite | 28 passed. In-memory storage exercised owner isolation, interrupted/partial writes, stale plans, expected cursor replay, bounded restore, retention and failed revocation. |
| Synthetic CSV round trip | 10/9/9 groups across three schemas. All 47/41/45 custom-field mappings passed across 6/10/80 records. Both parent reference columns accounted for 160 source values. |
| React DOM flow, Node 22.23.5 | Passed with both plain and pretty REST roots. The shipping interface ran with real React and a simulated REST service. Covered destination selection, escaping, mapping override, preflight invalidation, consent, progress, spreadsheet-safe report encoding, history and rollback. |
| ZIP verification | 18 distribution files matched their source bytes. A second build produced identical bytes. CRC, packaged JavaScript syntax, PHP lint and all three emblem comparisons passed. |

## Compatibility evidence

| Environment | Status |
| --- | --- |
| PHP 8.1.22 / Node 22.23.5 | Standalone checks executed. Node is used only for development tests. |
| WordPress 6.8.3 / PHP 8.2 / MariaDB 10.11.11 / Pods 3.3.9.2 / Yoast 25.8 | Pinned disposable integration matrix. The runner stopped before provisioning because Docker Compose is unavailable. The shell also failed DNS resolution for the official package host. |
| Local MySQL 8.0.16 | A disposable data directory initialized. The sandbox denied database socket creation. Cross-process locking and interruption remain unverified. |
| Chromium | Local Playwright launches of installed Chrome exited with SIGABRT before page load. Desktop/mobile rendering and live WordPress browser interactions remain open. |
| PHP 8.0 and WordPress 6.5 minimums in plugin header | Declared minimums. This run did not qualify these combinations. |
| Client staging | Pending. All executed fixtures were synthetic. |

## Reproduce the release gate

Build with `python3 scripts/package.py`. On a Docker-capable host with npm, run the exact archive through both the native and browser suites:

```sh
RPI_BROWSER=1 \
RPI_PLUGIN_ZIP="$PWD/dist/redux-pods-importer-0.2.0-alpha.1.zip" \
./tests/integration/run.sh
```

The expected native evidence includes 4,292 post-import field checks via Pods, 160 resolved parent IDs, six preserved pre-existing IDs, protected metadata checks and dry-run content snapshots. This remains an outstanding gate. [Disposable suite](../tests/integration/README.md) · [Isolated UI tests](../tests/ui/README.md)

## Independent crash qualification · 16 December 2026

A newly installed WordPress 7.2 site with PHP 8.2.29, Pods 3.3.9.2, Yoast 29.0 and the WordPress SQLite integration 3.0.0 completed three forced process terminations. Each worker held the importer lock inside a native post-save hook. A concurrent request received HTTP status 409 from the REST dispatcher. After termination, a new process observed one draft with the expected identity and preserved the pending intent. Replaying interrupted imports left the content digest unchanged. For an interrupted rollback, verification rejected partially restored SEO metadata, accepted a manual repair to the saved before-value, and replayed without a content write. Forgetting each job removed its snapshot.

The SQLite lab used separate PHP processes against an on-disk database. It seeded the owner-bound source using the shipping file decoder. The Apache/MariaDB workflow separately exercises real multipart HTTP. The new MySQL/MariaDB process-death checks and backed-up client staging run await execution.

The isolated WordPress 7.2 SQLite lab completed the durable queue acceptance case with 22 distinct drafts. It paused before the first write, removed both original transients, resumed in bounded cron ticks across fresh PHP processes, and read every synthetic Pods value back. Replayed start and completion left receipts unchanged. Forgetting the job cleared its approved row storage.

Named presets and ordered field rules passed a native WordPress/Pods/SQLite run covering owner isolation, conflicting revisions, changed headers, explicit exclusions, filtered-row receipts and fresh field read-back. The WebKit import fixture saved, reapplied and removed a named preset and restored its column rule at 1280, 820 and 375 px.

The filtered export passed on WordPress 7.2 with native Pods and SQLite. Two independent REST pages returned the selected labels and values in order. The test excluded new IDs and records outside the author, date, title and status filters, rejected altered and cross-owner cursors, and preserved protected metadata. A WebKit fixture exercised the column composer and verified streamed CSV bytes including quote escaping and formula protection at three widths.

Flat JSON, JSON Lines and XML produced the same draft identity, UTF-8 text and leading-zero decimal string on a real WordPress installation with Pods and SQLite. The latter two reads yielded skips after the original create. Native decoder tests covered inconsistent fields, duplicate escaped keys, exact decimal tokens, XML entities, nested values and malformed input.

Yoast index qualification on WordPress 7.2 and Yoast 29.0 verified that an SEO-only update and rollback both changed the provider’s stored indexable description immediately. The test explicitly enabled Yoast indexing on the disposable local host. Separate-process crash tests passed after moving approved Yoast metadata into the native WordPress save operation.

Dedicated native recovery tests restored an absent Pods field, a present-empty Pods field, an absent Yoast key, the original relationship target and the exact stored currency value. A trashed parent blocked rollback before writes. A change from absent to present-empty stopped stale execution, and multiple stored values blocked review of a single-valued field. [Private staging evidence](RELEASE-ACCEPTANCE.md)

A deleted synthetic administrator with a queued plan was marked unowned by a separate WordPress worker. A second administrator then completed 22 draft records across bounded ticks on the same database.

A WordPress HTTP transport fixture streamed a named feed into a private temporary file and the shipping importer saved its reviewed Pods value on SQLite. The test rejected client endpoint overrides, redirects, incomplete transfers and digest mismatches and checked temporary file cleanup. WebKit exercised selecting a named connection, previewing the feed and switching back to local upload at all three widths. A live external feed remains a separate transport qualification.

Two independent Pods media schemas passed on a native WordPress database. Single-image and gallery fields accepted a Media Library URL and existing IDs, retained source order, restored the prior IDs and preserved attachment bytes, parents and the existing featured image. A separate WordPress process read each selection after the write and the restore. Preflight rejected text attachments in image fields and rejected implicit reparenting.

A clean ZIP installation of the presence-aware recovery milestone passed the 96-record synthetic suite on WordPress 7.2 with Pods 3.3.9.2, Yoast 29.0 and SQLite. A fresh PHP process checked 4,292 native values including 160 parent relationships. That installation also passed the constraints, crash, queue, presets, export, structured source, SEO indexing and typed restore checks. REST calls used the local PHP request harness.

The shared delimited reader parsed a 20 MB generated file with 2,000 complete records and less than 12 MiB of additional peak allocation in the standalone test. Boundary cases split an escaped quote pair, a UTF-8 code point and CRLF across 64 KiB reads. The existing CSV and ZIP tests passed.

Independent WordPress workers exercised receipt archiving, paged history, an archived tail duplicated by the authoritative checkpoint, and complete removal of both row payloads and receipts. The three forced process-death tests and typed rollback passed on the new journal. The full 18-case desktop, tablet and mobile WebKit fixture passed.

The shipping WP-CLI commands reviewed and admitted a 5.34 MB delimited file with 1,100 records on WordPress 7.2, Pods and SQLite. Missing confirmation and changed input were rejected. Duplicate admission returned the original job. After the source was removed, 55 independent worker ticks completed processing. A fresh WordPress process checked 22 pages of receipts, all 1,097 filtered rows and all 4,800 characters of each of the three created rich-text values. An earlier test identified the implicit Pods 255-character text limit. The corrected preflight blocked all three overlength text values before admission. A second WordPress installation using the packaged plugin passed the 1,005-row streaming regression.

On WordPress and SQLite, a 20,000-row journal with 139 sparse recovery snapshots completed erasure across two separate requests. The first removed exactly 128. Restoration was blocked during removal, a lost final response could be retried, and the adjacent job retained its snapshot. The History workflow passed the three WebKit widths.

A two-sheet XLSX with an offset header passed worksheet selection, signed review, native draft creation and duplicate-free replay on WordPress 7.2 and Pods. Read-back preserved accented rich text, an ampersand and all digits of a long decimal. A separate PhpSpreadsheet-produced workbook preserved its long zero-prefixed identifier. Parser fixtures covered hidden sheets, formulas, errors, out-of-order coordinates, unknown shared strings, numeric date styles and document-type rejection.

WebKit exercised worksheet discovery, explicit selection, changing the header row and inspecting the resulting preview at 1280, 820 and 375 px.

An independently killed WordPress worker left a known existing update pending. Explicit verification rejected a modified SEO value without changing content. Once the native fields matched the saved expected values, verification acknowledged exactly one row, retained its recovery eligibility and stopped the job. Retrying yielded the same receipt. An interrupted creation without proven identity was rejected. The three-width WebKit History test exercised the separate live-record confirmation.

A native export produced the same first page after saving and reapplying its renamed columns, author, date and title filters. The service rejected cross-owner loading, stale replacement and unconfirmed deletion. Import presets passed their existing native round trip against the shared library. Three WebKit widths saved, applied and removed an export preset before verifying the downloaded bytes.

The 0.5.0-alpha.3 ZIP rendered all six importer pages and one unrelated Tools page through the native WordPress admin entry point on an authenticated disposable site. WordPress notice callbacks, late notices and the toolbar update indicator were suppressed on the importer pages and appeared on the control page. The native toolbar and menu rendered throughout. All 18 WebKit runs checked unclassed promotional markup added to five locations, late notices and continued access to importer feedback, navigation and session helpers.

The complete 0.5.0-alpha.2 ZIP qualification passed on a fresh WordPress 7.2 installation with Pods 3.3.9.2, Yoast 29.0 and SQLite. Twenty runner steps covered installation, activation/deactivation, native menu registration, schema constraints, 4,292 values over 96 records, process death, jobs, presets, exports, structured sources, Yoast, typed restore, feed transport, media, large files, retention and workbooks. The package also re-reviewed all 85 approved records on the private staging copy with zero proposed writes or blocked rows. The five matched routes again passed all 20 widget and 15 Yoast output checks.

A native WordPress history workflow renamed an existing import, detected an obsolete revision, saved a changed mapping without modifying content, then updated the same post through a separately signed revision. The original receipt remained intact. Cached, expired and legacy source handling, owner isolation and explicit stop-and-delete of an active job passed. After deletion, a fresh read found the revised field and original protected body. WebKit exercised editing and saving from the wizard and confirming or cancelling deletion from History at all three widths.
On a native WordPress database a suspended builder resumed after its reservation was revoked and its public token re-used. The late write was refused, the replacement stayed readable, and an independent lookup found zero stale payloads. A legacy approved row remained readable and removable after the storage upgrade.

A real WP-CLI job submitted twice for the same UTC time kept one identity. After the source file was removed, an early worker tick made no change. Two independent worker ticks after the start produced exactly one draft. Native tests covered pause and resume, stale starts and an expired source. WebKit retried the same scheduled request after a lost response at 1280, 820 and 375 px.

With the raw source expired, a native editor retrieved the saved column names and zero sample values, changed a mapping and saved it. Server-side validation required a replacement file. An independently reviewed streaming revision used the saved import configuration, rejected an obsolete approval digest and created the expected native value with a link to the first job. WebKit verified editing, validation gating and source reattachment at all three widths.

The 0.5.0-alpha.4 ZIP completed all 23 fresh-install stages on WordPress 7.2 and SQLite, including the admin-notice control, history editing and admission-generation regression. The 0.5.0-alpha.5 archive passed 18 WebKit workspace checks and six additional editing and scheduling cases. A real WP-CLI binary created a draft from a semicolon-delimited source, then used the saved import token to review another source and create a linked revision. A separate database connection verified both drafts and their titles.

The 0.5.0-alpha.6 ZIP passed a real WordPress rollback review containing a live update, drafts, an intervening edit and a new record. Approval transfer to another row, expired approval, missing live consent and a post-review conflict were refused. Two selected restores and replay preserved the unrelated content and the created draft. A killed worker stopped between the core and SEO portions of a signed restore. An independent process detected the partial result and retained its journal. All 18 standard WebKit cases and six additional bulk rollback and expired-source editing scenarios passed. Native edit/delete and admin notice checks passed from the same ZIP.

The 0.5.0-alpha.7 ZIP produced identical reviewed values from CSV, JSON and JSON Lines with joined columns, blank fallbacks and explicit dates. Native WordPress read-back preserved a leap date, a zero-prefixed fallback, a literal zero and an empty optional cell. An impossible date identified its exact row and rule and blocked admission. A preset refused a replacement file missing its secondary column. The isolated rule tests exercised all 36 input/output format combinations. WebKit retained the second column and separator through a preset round trip at three widths.

A separate-process test on WordPress reproduced a false interruption in alpha.7 when a worker was killed just before saving a skipped receipt. On the alpha.8 ZIP, termination immediately before and after the same acknowledgment left a running queued job at the correct cursor. The next worker completed it, and a fresh read found exactly two expected native drafts and three ordered receipts.

The alpha.9 builder preserved ordinals and a large quoted multibyte payload across row-count and byte boundaries. An independently suspended builder could not publish into a replacement after its first 50 rows had been stored. Killing another builder at that boundary and expiring its reservation removed all unpublished rows. An isolated MySQL 8.0.16 initialize-time SQL run verified the guarded batch insert, rejection of a stale generation and exact payload lookup. The WordPress tests used SQLite.

On the same machine, two 63,297,803-byte fixtures each reviewed 20,000 records with two proposed drafts and 19,998 filtered rows. The extra 20,001st row was rejected. Re-reading the file and admitting the signed plan took 237.2 seconds on alpha.7 and 96.1 seconds on alpha.9. Both runs removed the original source after admission. These observations include WordPress startup and concurrent test load.

The 0.5.0-alpha.9 history workflow also ran through WebKit with the native WordPress admin markup, localized plugin configuration and a real authenticated SQLite site. Fourteen REST calls were dispatched through separate PHP processes using the session cookie and browser nonce. The browser opened and renamed the original job, switched a field mapping, saved it, reviewed and executed the revision, cancelled deletion once and then confirmed it. Fresh database reads verified that saving made no content change, the revision updated the same post ID, the protected body survived deletion and the linked revision retained its receipt. The injected announcement was suppressed and the unrelated promotion was hidden. This local transport exercised WordPress REST dispatch. Authenticated HTTP and Chromium remain a separate release gate.

Both 20,000-row jobs ran to completion without their source files. Each used 101 separate PHP worker processes. A fresh database connection verified the two expected draft IDs and their 3,120-character native fields. Two hundred pages per job verified all receipt ordinals, two creations and 19,998 skips. Worker execution and final read-back took 1,636.6 seconds on alpha.7 and 1,468.9 seconds on alpha.9 on this host. The workload exercised selective imports at the row limit. Throughput for 20,000 content writes remains unmeasured.

On the current ZIP, native WP-CLI used an existing import’s saved semicolon-delimited settings to schedule a revision for a real UTC start time. Repeating admission returned the same token. The source was removed before the first tick, an early tick made no change, and repeated due ticks left exactly one revision draft. Independent reads verified both drafts, their titles and their import lineage.

GitHub Actions run 49803778299 on `develop` commit `080211b` built the identical alpha.9 ZIP and passed the complete disposable WordPress/MariaDB suite and authenticated Chromium workflow at 1280 and 375 px. The native read-back verified 4,292 values and 160 relationships. The job log records the skipped-row crash, interrupted restore, batch reservation, editing, deletion and field rule regressions. [GitHub acceptance run](https://github.com/SaziRules/Redux-Pods-Importer/actions/runs/49803778299)

Fresh WordPress 7.2 installations with PHP 8.2.29, Pods 3.3.9.2, Yoast 29.0 and the disk-backed WordPress SQLite integration passed all 24 stages on alpha.5, all 26 on alpha.7 and all 27 on both alpha.8 and alpha.9. The alpha.9 run included edit and delete, interrupted plan reservation, scheduled execution, selective rollback, cross-column rules and recovery of skipped rows.

## Opt-in recovery of created drafts

On a disposable WordPress 7.2 site with Pods 3.3.9.2, Yoast 29.0 and a file-backed database, Import History moved a selected draft to native Trash and WordPress restored it with its original ID and slug. Later edits to body or Elementor metadata, a published status, an attachment, a comment and an incoming Pods link each invalidated the original approval. A worker killed before the native change retried from the unchanged draft. A second worker killed after the change reconciled the receipt with matching database content digests before and after verification. WebKit exercised draft selection, fresh confirmation and separate live consent at 1280, 820 and 375 pixels.

## Import History action icons

WebKit at 1280, 820 and 375 pixels rendered the eye, pencil and trash glyphs on the shipping History screen. The tests checked their accessible names, tooltips, link and button semantics, target sizes, inspection and deletion confirmation. The mobile History rows fit all three 44-pixel controls. A separate WebKit run on native WordPress admin markup used 17 authenticated REST requests to inspect, rename, revise and delete a saved import. Native database reads verified that saving the mapping preserved the post and deleting the original history preserved the revised post and its separate job.

## Structured export files and WP-CLI

Alpha.12 installed from the 32-file ZIP on WordPress 7.2, PHP 8.2.29, Pods 3.3.9.2, Yoast 29.0 and the file-backed SQLite integration. Native REST returned independently paged CSV, TSV, JSON Lines, JSON and XML. Reopening the exact JSON and XML downloads in the importer matched the original IDs and proposed zero changes. An empty result produced a complete document. A separate native permission test omitted the first record without emitting an invalid separator and returned the next 110 records in order. All six screens passed WebKit at 1280, 820 and 375 pixels, including multi-page JSON and XML downloads.

The installed WP-CLI exported 111 actual drafts over three pages in each of the five formats. Independent parsers compared every ID, label and field with its original, including CRLF, Unicode, quotes and leading zeros. Configurations and owner-scoped presets worked. Files had mode 0600. A second account could not load the preset. A last-page XML encoding failure left no partial destination. Two simultaneous exporters targeting one filename produced exactly one complete file. The tested ZIP has SHA-256 `d582c3743111bc705a9cac5c4ec46664fb134999853165ad541a95e777540f47`.

The icon workflow from local alpha.11 completed all 28 fresh-install stages on WordPress 7.2 with PHP 8.2.29, Pods 3.3.9.2, Yoast 29.0 and file-backed SQLite, including editing, confirmed deletion, announcement suppression, native Trash and worker termination during rollback.

## Interrupted creation identity

The alpha.13 ZIP installed through WordPress on the disk-backed SQLite lab. Eight separate-process crash cases covered an interruption before recording the draft identity, a site-owned metadata collision, a successful early draft save, a missing Pods write, a replaced identity row, a completed fingerprint before acknowledgment, an existing update and a partial rollback. The native read-back kept every uncertain or mixed case pending. The two verifiable creations produced exactly one receipt apiece. Only the completed fingerprint retained Trash eligibility. Retrying verification preserved the complete posts, post metadata and Pods relationship tables. The History fixture also passed WebKit at 1280, 820 and 375 px. The tested installer has SHA-256 `fd7cc3b811e3061136e8225daffeaa52b5c8474c57d03330cf6c0de9e4185ba8`.

## Continuing background work after verification

On alpha.13, a separate WordPress cron process terminated after creating a draft, and the next tick removed the original approved rows. Alpha.14 retained them after both browser transients expired. With two rows in the plan, the operator verified the original creation, then explicitly continued at cursor 1 with fresh live consent. Another administrator, a stale cursor and ordinary resume could not release the work. Termination between saving continuation consent and queue release left the work on hold. Retrying completed the original live update once. A delayed retry respected a subsequent pause. In a separate run an intervening edit stopped the remaining update and preserved the editor's value. Discarding before verification retained the first receipt and permanently revoked the remaining plan.

The final archive contains 32 files with SHA-256 `0fca1996634abaf1879a35b4c4c75ac7272c38f752fd51273b372441ddf63a50`. WebKit checked the icon controls, separate labels on named imports, recovery confirmation and fresh live consent at 1280, 820 and 375 pixels. WordPress 7.2, PHP 8.2.29, Pods 3.3.9.2, Yoast 29.0 and disk-backed SQLite supplied the native recovery cases. The final stylesheet was the only file changed after these database tests started.

After installing the final archive, WebKit exercised the icon actions in native WordPress admin markup with authenticated REST dispatch to a fresh WordPress process for each request. Seventeen requests covered inspecting the receipt, renaming the import, saving a mapping, reviewing and executing its revision, and confirming deletion of the original import. Independent database reads verified the original post ID and protected body, the revised value and the surviving revision history.
