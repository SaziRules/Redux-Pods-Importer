# Changelog

## 1.0.0 · 2026-12-21

- Release version `1.0.0` (`dist/redux-pods-importer-1.0.0.zip`) with production plugin headers and documentation while preserving explicit operational boundaries and staging guidance.
- Normalize blank `boolean` cells when `preserve_blank` is disabled so planned values, native Pods storage, post-write read-back and partial-recovery digests agree on logical `0`.
- Reject blank or tag-only `post_title` updates at preflight before custom fields are written.
- Enforce native Pods required-checkbox validation (`boolean_format_type = checkbox`) during preflight, preserved-field checks and rollback eligibility while still permitting `0` on required radio and dropdown booleans.
- Exclude `trash` and `auto-draft` posts from `post_title` duplicate and relationship lookups so trashed drafts can be recreated cleanly and do not ambiguate title references.
- Complete the clean-site 85-record `.pods.zip` package restoration and full three-store relationship, schema and Yoast metadata read-back verification.

## 0.5.0-alpha.36

- Stream flat JSON record arrays through browser uploads, resumable part transfers, WP-CLI, connected HTTPS feeds and durable background jobs up to 64 MiB, 20,000 rows and 500,000 cells while preserving native Pods definition JSON preview in the same picker.

## 0.5.0-alpha.35

- Resume disconnected streamed validation in the same browser tab from signed 25-row comparison checkpoints after revalidating earlier rows. Admission still requires a complete whole-source review signature.

## 0.5.0-alpha.34

- Upload native Pods Migrate Packages definition JSON directly in Import / Update to preview groups and fields and create missing Pod definitions before importing records.

## 0.5.0-alpha.33

- Bundle up to 256 verified local Media Library originals referenced by supported Pods file fields inside History `.pods.zip` packages, with separate destination-parent review, SHA-256 attachment reuse and filename collision preservation.

## 0.5.0-alpha.32

- Identify circular post relationships in portable packages and offer a separately reviewed, rollback-eligible update pass for deferred optional links once target records exist.

## 0.5.0-alpha.31

- Download portable `.pods.zip` archives from Import History combining native Pods definitions and record sets, recreate missing Pods on another installation and review parent-first record sets with slug-resolved destination IDs.

## 0.5.0-alpha.30

- Stream delimited and JSON Lines feeds through the large-file import path. Retain the connection ID and SHA-256 in history for the approved feed.

## 0.5.0-alpha.29

- Show a centered Redux emblem during startup. Its ring turns when motion is enabled.
- Import History rows offer Preview, Edit, Delete and Download. Hover or focus an outline icon to see its label. The fourth action downloads the selected import's receipt CSV.

## 0.5.0-alpha.28

- Verify the original slug when moving an imported draft to Trash or confirming an interrupted move on WordPress versions before and after the 7.2 slug API rename.

## 0.5.0-alpha.27

- Resume interrupted browser uploads of delimited text and flat JSON Lines over 256 KiB. Verify the complete source before exposing its preview and recheck its bytes during validation and approval.
- Reopen a transfer after a lost acknowledgment or a browser restart by selecting the same file. Existing small files and structured formats continue using their current upload paths.

## 0.5.0-alpha.26

- Import larger CSV, TSV, delimited TXT and flat JSON Lines files through the existing wizard. WordPress upload limits apply.
- Keep private source rows in expiring, owner-scoped blocks, share them across edit sessions and verify every original cell again before approving the job.

## 0.5.0-alpha.25

- Stream browser validation above 25 rows when the browser supports readable responses. Field comparisons remain available on demand across pages and filters.
- Generate signed rows incrementally for review and approval. The wizard requests a compact admission receipt after validation.

## 0.5.0-alpha.24

- Review every receipt in an import from History and queue a background rollback. Published updates and moving eligible created drafts to Trash require separate opt-ins.
- Process selected rows in reverse source order under the original owner. A changed record or interrupted save stops the run and keeps its existing receipts available for recovery.

## 0.5.0-alpha.23

- Verify relationship storage before a mapped update and retain the original field and Pod configuration.
- Restore coherent one-way relationship and Media Library selections during reviewed recovery, with full native read-back.

## 0.5.0-alpha.22

- Check recorded relationship and media IDs against each storage representation enabled by Pods during a read-only receipt audit.
- Identify the specific storage source containing an unexpected selection, duplicate or different order.

## 0.5.0-alpha.21

- Export the current records from a selected import in source order through Pods Explorer or WP-CLI.
- Save the selection in an export preset. A changed receipt set invalidates outstanding download cursors.

## 0.5.0-alpha.20

- Review and restore supported mapped fields after a native save error on an existing record.
- Retain the original failure, cursor and restored before-image through repeated recovery interruptions.

## 0.5.0-alpha.19

- Review native fields in an interrupted update or rollback and restore eligible differences after explicit confirmation.
- Preserve the remaining recovery intent across a second worker interruption and audit the terminal receipt against the original row.

## 0.5.0-alpha.18

Audit completed or stopped imports from WP-CLI with row-level native comparisons, separate SEO index notices, reference checks and an optional strict exit status. Restored rows use their own before image or Trash fingerprint. Older receipts report which evidence is available.

## 0.5.0-alpha.17

Stream flat JSON Lines into WP-CLI review and durable execution using the same field and precision rules as file upload. Both `.jsonl` and `.ndjson` support up to 64 MiB, 20,000 records and 500,000 source cells. The worker continues from its approved rows after the source file is removed.

## 0.5.0-alpha.16

Resume rows interrupted during snapshot preparation, preserve earlier receipts and repeat freshness checks before entering any content writer. Keep uncommitted snapshots private and discard them when an intervening edit invalidates the reviewed row.

## 0.5.0-alpha.15

Preserve the stored WordPress GUID and original publication dates through Pods, WordPress, rollback and draft Trash writes. Published SEO receipts flag missing or differing Yoast index entries. Administrators can inspect a single published Pods record with WP-CLI and request a reviewed native refresh when the site enables Yoast indexing.

## 0.5.0-alpha.14 · 2026-12-16

- Preserve remaining approved background rows after worker termination. Verify the interrupted record, then explicitly continue from its saved position in History. Live records require fresh consent. Operators can discard remaining work and keep recovery history.

## 0.5.0-alpha.13 · 2026-12-16

- Import History can verify a draft created by an interrupted worker. It checks the original WordPress identity and every reviewed field before recording one creation receipt. An early interruption still requires individual review for Trash.

## 0.5.0-alpha.12 · 2026-12-16

- Export a complete JSON array or XML document from Pods Explorer. All five export formats use the same paged encoder and retain named filters, field order and labels.
- List saved export presets and stream a selected projection to a new file through WP-CLI. A failed or concurrent export preserves the existing destination.

## 0.5.0-alpha.11 · 2026-12-16

- Use an eye, pencil and trash icon for Inspect, Edit and Delete in Import History. The controls have accessible names, tooltips and larger touch targets. Delete still requires explicit confirmation.

## 0.5.0-alpha.10 · 2026-12-16

- Undo a verified draft creation from Import History. Review and explicitly select drafts for native WordPress Trash. Recheck content, metadata, terms, dependencies and permissions and retain the created ID and receipt.
- Retry an interrupted Trash operation on an unchanged draft, or verify a completed move from native evidence after the worker stops.

## 0.5.0-alpha.9 · 2026-12-16

- Save approved plans in SQL batches bounded by row count and encoded size. Each statement verifies the owner and active reservation generation before inserting any rows.

## 0.5.0-alpha.8 · 2026-12-16

- A worker killed while acknowledging a skipped record resumes from its last committed cursor. Filtered or already-current records never open a content write intent.

## 0.5.0-alpha.7 · 2026-12-16

- Convert explicitly formatted calendar dates, join two source columns and fill blanks from a fallback column. Invalid dates identify the row and rule in validation. Named presets retain the selected formats, secondary column and separator.

## 0.5.0-alpha.6 · 2026-12-16

- Review up to 50 import receipts together and restore selected updates. Each row carries its own approval, live-record confirmation and fresh conflict check. Completed restores remain visible if a later row stops the batch.
- Show the import ID and link revisions to their original history.

## 0.5.0-alpha.5 · 2026-12-16

- Edit saved field assignments after the source expires. Use the same settings from WP-CLI with a new local file and retain the link to the original import.
- Schedule a reviewed job in the wizard or WP-CLI. The durable worker enforces its start time across pauses, restarts and source expiry.

## 0.5.0-alpha.4 · 2026-12-16

- Isolate approved rows by admission attempt so an expired builder cannot affect a replacement job.
- Expose Edit import and Delete import in History. Rename an import, change and save its reusable configuration, and run a separately reviewed revision. Deletion removes its private job and recovery data while retaining WordPress records.

## 0.5.0-alpha.3 · 2026-12-16

- Suppress WordPress announcements and third-party promotions on the six importer screens. Keep the native navigation, session dialog and importer feedback.
- Verify interrupted existing updates against the expected native values. Keep the job stopped after recording a verified receipt.
- Save and reapply private export presets with typed columns, labels, filters and format.

## 0.5.0-alpha.2 · 2026-12-16

- Review and enqueue large CSV, TSV and TXT imports with WP-CLI. Store paged receipts and resume bounded snapshot erasure after interruption.
- Import XLSX worksheets, flat JSON, JSON Lines and XML. Fetch fixed HTTPS feeds through WordPress and review their snapshots.
- Save named mapping presets with ordered transforms and filters. Export selected and renamed fields to CSV, TSV or JSON Lines.
- Import existing Media Library selections. Restore eligible relationships, media selections, numeric values and the physical presence of mapped metadata. Update the Yoast index through native save hooks.
- Qualify the approved five-service staging population, ten draft areas and seventy draft children on a private backup, including all 140 parent links.

## 0.5.0-alpha.1 · 2026-12-16

- Store approved rows individually and offer durable background execution, pause and resume in the existing admin workspace.
- Verify interrupted restores against the saved before image. Exercise real PHP worker death and lock contention on a dedicated WordPress database.

## 0.4.0-alpha.1 · 2026-12-11

- Require a matching, owner-bound review before staging an import. Unsigned requests return a read-only preview. Previously staged unsigned jobs must be revalidated before processing another row.
- Detect multiple source identities that resolve to the same post ID, including alternate numeric forms. Honor native status lists for relationship targets.
- Reject decimal and currency values that the installed Pods encoder would round or reinterpret. Include precision and effective format in the reviewed schema.
- Import local tab-separated files, delimited text and bounded, single-table ZIP archives through the existing six-step wizard.
- Download and reload typed mapping templates. Templates preserve exclusions and manual overrides, validate the current destination and headers, and contain no source rows or approval.
- Add the platform feature matrix, read-only clone inspection and transaction-scoped native Site Shell tests. Verify 6 synthetic updates, 90 creations, 4,292 field values and 160 parent links on Redux Labs.

## 0.3.0-alpha.4 · 2026-12-11

- Restore the WordPress sidebar, native folding and mobile drawer on all importer screens. Give the Redux workspace a desktop product rail and a compact header on smaller screens.
- Introduce the Redux blue-to-red gradient, original import artwork, and shared heading and surface styles across Dashboard, Import, Pods Explorer, Import History, Settings and System Status.
- Refine mode selection, sample download, source upload and the visual mapper. Keep the gradient heading compact during mapping, validation and execution.

## 0.3.0-alpha.3 · 2026-12-11

- Make Import / Update the first WordPress menu destination. Add a Redux navigation rail, compact mobile navigation and a return link to WordPress.
- Reorganize local CSV upload around a file preview, delimiter-aware sample download and contextual requirements. Show record strategies and discovered Pods as selectable cards.
- Add visual mapping with searchable CSV headers, per-row samples, drag-and-drop and keyboard/touch assignment. Compact table mode shares the same selections.
- Display separate created, updated, skipped and error counts from execution receipts. Recent row activity and filterable results complement the complete downloadable report.

## 0.3.0-alpha.2 · 2026-12-11

- Recompose the dashboard around the import action, live schema counts and recent jobs. Bundle original folded-metal artwork and a licensed local Geist font.
- Add a persistent source/destination strip, a clearer upload area, real mapping coverage and group totals. Keep destination identifiers visible during horizontal table scrolling.
- Give Pods Explorer a destination directory with machine name and storage, and separate settings and system diagnostics into clearer reading areas.
- Refine the phone layout and extend offline browser coverage to the tablet viewport.

## 0.3.0-alpha.1 · 2026-12-11

- Replace the dark application shell with six WordPress admin screens, a light dashboard, the original full-colour header emblem and the supplied white menu icon.
- Add per-account Easy/Advanced mode and import defaults, searchable Pods Explorer, actual schema and history statistics, and runtime diagnostics.
- Guide each CSV through upload, configuration, grouped field mapping, validation, confirmation and results. Show source samples, filtered field groups, row changes, live-record consent and recoverable execution checkpoints.
- Add a read-only preflight option and bind approval to the reviewed configuration and records. Keep existing REST clients, Pods writes, bounded recovery and downloadable reports compatible.
- Extend UI coverage to desktop and mobile, large schemas, failures and native WordPress menu registration.

## 0.2.0-alpha.1 · 2026-12-11

Development candidate for disposable-site evaluation.

- Limit writes to permitted custom post types and explicitly supported destinations. Expose configured Pods groups, literal defaults, field restrictions and relationship limits/statuses.
- Parse strict UTF-8 CSV with a quoted BOM header, multiline fields and explicit size bounds. Explain matching suggestions, block ambiguities and expose same-named Pods/Yoast fields separately.
- Add post ID and eligible unique field identity alongside slug. Preview before/after values, detect concurrent mapped changes, re-resolve relationships, and check persisted values through the owning API.
- Add manually mapped Yoast canonical URLs. Retain draft-only creation, separate live-update approval, protected content boundaries and skip for unchanged records.
- Add persistent per-owner history, replay-safe execution cursors, per-row snapshots and bounded restoration. Preserve the known post ID on partial draft writes.
- Update the WordPress React workspace with source preview, field diffs, progress, themed responsive layouts and recovery controls. Ship the approved emblem and locally bundled interface fonts.
- Add synthetic regression tests, an isolated WordPress/Pods/Yoast acceptance runner, a live admin browser test and a deterministic plugin ZIP build.

## 0.1.0-alpha

Imported the original WordPress plugin, documentation and offline smoke tests from the supplied archive at commit `00aaa7e`.
