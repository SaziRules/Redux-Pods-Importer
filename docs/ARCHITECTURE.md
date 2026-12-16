# Architecture

## Files in History packages

The version 2 manifest inventories each transported attachment by original uploads path and SHA-256. An archive member holds one local original even when several fields select it. The reader checks member counts, sizes, digests, native types and references from the record sets before showing a preview. Verified chunks enter the same expiring, per-owner private storage as staged records. Version 1 remains readable.

Media preparation has a separate confirmation. The server binds each decision to its file and destination parent and processes one attachment under the site writer lock per request. It can resume a partially written file after comparing its prefix, publish verified bytes without replacing another file and find an interrupted native insert from its site-specific ownership marker. Native IDs are resolved on the receiving site. A receipt rollback restores the previous file-field selection. Separately added Media Library items remain available to other records.

## Portable relationship restoration

The package reader inspects populated, internal post relationships during JSON Lines validation. It starts with required dependencies and adds optional ones as long as the target can be imported first. An optional field that would close a cycle is deferred. A required-only cycle stays in the record review and is identified as needing existing targets. The complete source and native definition remain available for populated destinations.

Each phase forks an owner-bound source. A deferred-field review uses the normal schema, signed plans, record permissions, active-status checks, native writes, receipts and rollback. Its allowed destinations are the original slug and the deferred relationship fields, with the original column names. It uses update-only matching and preserves blanks. A missing record blocks approval. The same restrictions apply to inline and disk-backed sources.

## Native identity and Yoast index verification

A site- and ID-scoped final WordPress post-data filter reapplies the original raw GUID and both publication dates during each native write. The writer removes the filter in a finally block and verifies the unchanged fields. For published SEO writes the receipt reads the provider’s index table and reports missing or differing fields. The read path avoids the provider ORM’s automatic migrations. A confirmed single-post CLI refresh delegates writes to Yoast, rechecks native values and respects the provider environment setting.

The plugin registers six capability-gated WordPress admin pages in `includes/admin.php`. The first native submenu opens Import / Update. The existing dashboard and import URLs remain directly addressable. Each screen renders a product rail within the plugin root on viewports wider than 1100 px. At smaller widths the rail becomes a brand header with a contextual action. The native WordPress sidebar and mobile drawer retain the layout and behavior that core provides. The shared page heading supplies the Redux gradient. Upload and Dashboard add a bundled illustration, while later wizard steps use a compact heading. Only Import loads the wizard entry point and its stylesheet. All brand assets and fonts are local.

Configuration selects a real strategy and discovered destination. The visual palette and compact table edit the same destination-to-header mapping. Assignments made with a pointer, keyboard or touch follow the same state update and review invalidation path. The sample CSV is generated in the browser using the active delimiter. Import totals and recent activity derive from returned execution receipts.

The dashboard counts supported custom fields from the permitted schemas and saved imports from the owner's journal. Preferences are site-specific WordPress user options. Changing the interface mode affects configuration visibility. Consent, validation and write boundaries apply in both modes.

## Import path

1. **Discover.** `includes/schema.php` loads each permitted custom post type’s Pods definition, checks meta storage and reads the configured custom fields. Native object properties and aliases are excluded from the Pods writer. A descriptor carries destination key, type, group label, required/default information, match eligibility and relationship configuration. Restricted configurations return an unsupported descriptor.
2. **Ingest and map.** `includes/csv.php` accepts bounded UTF-8 input from PHP’s verified multipart temporary upload. TSV enforces tabs and TXT honors the selected delimiter. When ZipArchive is available, the reader streams a single delimited member without filesystem extraction and checks expanded size and CRC. The parser validates quoting, width and field counts before storing rows. `includes/mapping.php` reserves exact headers first and declines collisions across headers or destinations. Manual choices are revalidated on the server.
3. **Plan.** `includes/engine.php` identifies records inside the selected type, applies blank/required rules, resolves relationships and generates mapped before/after values. An approved plan includes identities, the schema fingerprint and the original relationship inputs. The wizard first requests a read-only preview. It returns an owner- and source-bound review signature and field diffs. The preview avoids expired-transient cleanup and holds database-backed Pods schema cache entries in request memory. Only an explicit approval stages an executable token. Under the journal lock it recomputes the plan and checks the signature before replacing any prior plan. Requests without a review signature default to a read-only preview. Staging requires its matching signature. Plans saved before mandatory review must be revalidated before advancing. Runtime writes from unrelated WordPress or third-party hooks require verification on the target site.
4. **Execute.** `includes/rest.php` accepts the plan token and expected cursor. The journal serializes importer requests. Before a row writes, it saves the row intent and snapshot. The engine checks capabilities, target identity, current status, modified time, mapped values, required preserved fields and relationships. Draft creation and mapped title/excerpt updates use WordPress post APIs. Configured custom fields use native Pods save with arbitrary custom fields disabled. Yoast uses an explicit metadata allowlist.
5. **Verify and recover.** The engine compares the persisted result to the planned values. The reader uses WordPress raw core fields, allowlisted SEO metadata and native Pods raw fields/relationship IDs. The journal stores progress and results before acknowledging a row. Old cursor requests return recorded progress. Unexpected process termination leaves the outstanding intent visible. See [the recovery contract](RECOVERY.md).

During draft insertion, WordPress processes a private UUID before mapped SEO metadata and the subsequent Pods save. A callback scoped to that insertion journals the database-assigned post and metadata IDs on the first native add. Reconciliation checks the recorded metadata primary key, key name and UUID and reads every mapped field under the site lock. The original completion fingerprint independently controls eligibility for Trash. The journal omits the private identifier from REST responses.

## REST contract

Routes use the `redux-importer/v1` namespace, WordPress cookie authentication, `X-WP-Nonce` and the `manage_options` capability. All tokens are keyed to the current site and user. Browsers use the server-provided REST root for pretty or plain permalinks.

| Route | Input | Response |
| --- | --- | --- |
| GET pods | None | Available names, labels and storage |
| GET schema | Pod, optional source token | Descriptors alone, or descriptors plus mapping and reasons |
| POST upload | Multipart local data file and delimiter | Source token, name, row count, headers, first two rows, detected format and delimiter, optional archive member |
| POST preflight | Source token, Pod, mapping, options, `preview_only: true` | Counts, blocked/live records, row changes and `review_hash`. No executable token. |
| POST preflight | Same configuration and `review_hash` | Executable token after matching review. Returns HTTP 409 for a changed review. Omitting both review fields produces a read-only preview. |
| POST preferences | Validated subset of current-user mode and new-import defaults | Complete saved settings |
| POST execute | Plan token, expected integer cursor, confirmation and live approval | Saved cursor, results, done/stopped state and pending intent |
| GET history | Optional token and CSV row | Owner’s jobs, one job, or its mapped row snapshot |
| POST edit-import | Import token, action and revision for saving | Owner's saved setup and a source or column-only editor |
| POST rollback-review | Import token, receipt offset and limit up to 50 | Current eligibility, row-specific expiring approvals and live-record flags |
| POST rollback | Token, row number, confirmation and live approval as applicable | Verified restoration. A batch approval binds the original snapshot, row, owner and site and returns a compact receipt. |
| POST discard / forget | Token, plus confirmation for forget | Executable session revocation or removal of a job and snapshots |

## Boundaries to qualify

MySQL/MariaDB connection-level locks coordinate importer requests. Native saves and third-party hooks do not form a transaction. The field reader compares logical values, including ordered relationship IDs and normalized decimal representations. Replay/restore is conservative when an outcome is uncertain. External editors and custom hooks remain outside the importer lock.

The exact Pods 3.3.9.2 sources distinguish configured fields from the combined native/configured list and expose relationship ID output and selection options. These source checks inform the adapter; deployed behavior must still pass the disposable suite. [Pod API](https://github.com/pods-framework/pods/blob/3.3.9.2/classes/Pods.php) · [Field API](https://github.com/pods-framework/pods/blob/3.3.9.2/src/Pods/Whatsit/Field.php) · [Relationship options](https://github.com/pods-framework/pods/blob/3.3.9.2/classes/fields/pick.php) · [WordPress REST authentication](https://developer.wordpress.org/rest-api/using-the-rest-api/authentication/)


## Portable mappings and native numeric review

The mapper serializes destination Pod, typed field identities, column names and exclusions into a versioned JSON file. It reads the entire candidate mapping and verifies it against the current schema and source headers before replacing any current assignments. A rejected template leaves the working mapping intact. Relationships additionally bind target type and multiplicity. The wizard discards any previous review after applying the file. Mapping files carry no credentials, source rows, record IDs or executable plans.

Number and currency fields expose native formatting options and effective separators. Conversion runs the installed Pods encoder and compares canonical decimal strings without floating-point equality. Precision or locale changes invalidate the schema fingerprint. Unknown or disabled numeric codecs make that field unavailable. Writes and post-write verification still use the owning API. [Native Pods save API](https://docs.pods.io/code/pods/save/)

## Approved row storage and background processing

On approval the site writes immutable rows in rpi_work_rows under a random plan token. An indexed owner-bound header in rpi_work_jobs becomes executable after every row is stored. A foreground request reads one approved row. Existing signed transient plans retain their original execution path. Staging a new plan revokes its predecessor. Abandoned foreground rows expire after one hour and the cron maintenance hook removes them. Preview creates neither job rows nor executable tokens.

Run in background records the initiator and their live-content consent before enabling a durable queue entry. The worker restores the owner's WordPress identity, checks current administrator and record permissions, and uses the same per-row journal, lock and native read-back as foreground execution. A tick handles up to twenty rows or twelve seconds between rows. Pause, stop and resume serialize with active writes. Completed jobs retain recovery history and release their approved payloads. Sites using an external cron runner can invoke the registered rpi_process_import_queue hook. WP-Cron needs a server trigger or normal site traffic.

Core and approved Yoast fields share a native WordPress post save. WordPress processes the allowlisted meta_input before post-save indexing hooks. A rollback uses the same ordering so the provider sees restored metadata. The plugin honors the host’s Yoast indexing configuration.

New journals store one authoritative row receipt with the durable cursor. Before the next content write or restore, the process archives that receipt in an owner-indexed table. A process death between archiving and updating the header leaves the same receipt available in both places. Reads overlay the authoritative header and return the row once. History supports offset/limit paging. Legacy journals continue to read and update their existing result arrays.

The WP-CLI path reads delimited records in fixed-size buffers and flat JSON Lines one bounded line at a time, signs each original row and prepared plan item, and stages immutable rows before publishing the job. JSON Lines upload and CLI review share a flat-object parser. The first record establishes column order, numeric tokens retain their exact text and every subsequent record must have the same keys. Confirmation checks the full digest and live-record consent. Queue admission is idempotent for the same owner and review. The worker and history use the same cursor, field read-back, per-row recovery and receipt storage as the admin UI.

Each admission attempt owns a distinct private namespace for its approved rows. A reservation publishes only rows from its own generation. Inserts check the current owner, job token and build generation in the database statement. Expired writers can clean up their own payloads without mutating a replacement approved under the same public job token. Upgraded version 1 and 2 jobs retain their original row keys.

A background worker that encounters an interrupted import retains the approved rows in a recovery state outside the cron selection. Reconciliation can also place the queue in this state before the next cron tick. After a matching native read-back commits the receipt and advances the cursor, the owner can release the remaining rows with a cursor-bound request and fresh live consent. The journal saves this request before the queue transition. Retrying the same request can finish a lost transition, while a later pause stays effective. Discarding the job revokes the durable rows before updating its history.

A skipped row needs only a receipt and cursor commit. If the process stops before acknowledgment, the durable worker can reread the same immutable row. If it stops afterward, the next process reads the advanced cursor. Content writes still require a separate durable intent and snapshot.

Plan admission buffers at most 50 encoded rows with a combined 256 KiB target. A larger individual row is stored on its own. Each SQL insert selects from the owner's current building reservation and includes its generation. A stopped builder cannot add rows to a replacement job. All expected ordinals must be contiguous, and publication follows the final successful batch.

## Export documents and local files

The export reader pages by WordPress post ID under an initial upper bound. Each request checks the schema, owner, filters, selected columns and record permissions. Raw rows remain available to existing API callers. A request with a download format receives the encoded fragment, its record count and the signed continuation. The continuation binds the format and records whether a previous page emitted data. This lets empty pages, an empty result set and page boundaries produce one complete JSON or XML document. JSON Lines retains independent records. CSV and TSV share formula protection and quoting.

Pods Explorer writes fragments to its download sink. WP-CLI loads the same column set from a local configuration or the operator's export preset. The file writer stages in the output directory, publishes a complete file with a hard link and removes its temporary name. Existing destination files survive concurrent exports and encoding failures. An operating-system interruption can leave a private temporary file in that directory.


## Receipt audits

WP-CLI reads terminal owner-bound journals in pages of 50. Each page discovers the current authorized schema and checks field ownership before querying saved destinations. It compares the current native result with the applicable after or restored before image. Old snapshots without physical metadata fingerprints retain logical comparison only. References are resolved from both the saved and current selections because Pods can hide a trashed target in its getter. Input CSV provenance, unrelated site data and frontend rendering require independent evidence. The command never repairs a record or changes a receipt.

## Mixed native updates

An interrupted update can contain both original and imported values. A per-owner, per-site HMAC binds the source row, checkpoint, operation, current logical and physical evidence, and review expiry. Under the importer lock the server repeats the inspection and saves the eligible field fingerprints before the first restoring write. A retry can only shrink that selection. Each field must match its original logical and physical state, a saved after-image or an unambiguous reviewed literal. For a mapped reference, the original checkpoint also records the field and Pod IDs and the enabled storage representations. Both the original and the proposed recovery must pass ordered-ID and target checks. A successful recovery reads back the entire before-image. The journal commits the terminal receipt and cursor together.

## Exporting an import run

An optional import filter resolves the signed-in owner’s terminal journal for the selected Pod. Each export request reads one indexed receipt window, merges the latest journaled receipt and applies WordPress query filters to at most one page of record IDs. A cursor records the last scanned source position so exclusively skipped or restored pages can still advance. The cursor signature includes the import token, committed row count and receipt revision. The importer lock keeps a receipt mutation from interleaving with that page. A later rollback invalidates the next page. Native field values and permissions are checked at read time. Deleting a selected import makes a dependent preset unavailable until the selection is changed.

## Physical relationship audit

The receipt reader resolves the actual Pods field and its configured save modes. For meta-backed selections it reads the individual ID entries in metadata insertion order and the packed ID list. For table-backed selections it reads the original Pod, field and item IDs ordered by relationship weight and row ID. Each comparison is bounded by the size of the recorded selection plus enough rows to detect an extra entry. Both integer IDs and their canonical decimal strings identify the same target. The audit reports which stores it checked for each relationship and file field. Independently, the native lookup still checks current target identity and permission.

## Background rollback

A read-only request reviews 25 consecutive receipts and signs the offset, category of each row, digest of the eligible snapshots and expiry against the current site, owner, import, receipt revision and prior rollback ID. Confirmation requires the entire contiguous sequence. Each immutable work row stores one compact page. The import journal keeps the chosen scope, reverse cursor, confirmed count and snapshot hashes for at most one current page.

The existing WordPress queue acquires the site writer lock, restores the original user context and repeats native row checks. It commits each restored receipt and rollback cursor together. A worker that dies after saving an intent leaves work stopped at that row for explicit recovery. A worker that dies after the terminal receipt continues at the next remaining row. A severed queue admission with no journal binding gets cleaned up without touching content. Retrying the same confirmed request returns the prior run status.

## Incremental browser validation

The authenticated preview stream emits a newline-delimited JSON record per source row and one signed summary at the end. Its row generator, digest and read-only context are shared with conventional JSON validation. During confirmation, the immutable work reservation consumes the same generator. A mismatch or blocked row prevents publication of the job and removes its unapproved reservation.

The browser checks each ordinal and the final row count. It decodes UTF-8 across response chunks and retains comparison values in tab-scoped UTF-8 pages. Viewing or filtering a page decodes the visible field comparisons. Filtering and pagination use compact row descriptors. An interrupted response requires a fresh validation. Hosting-layer buffering can affect the timing of visible progress.

## Large browser uploads

The multipart endpoint accepts delimited text, flat JSON arrays and JSON Lines up to the smaller of the WordPress upload limit and 64 MiB. The streaming readers bound each source to 20,000 records, 200 columns and 500,000 cells. Files within the original in-memory thresholds keep the existing session representation. Larger sources use immutable ordered blocks in the site work tables. A private session holds the headers, row and block counts, a source digest and two sample rows. Long sample values are shortened only for display. Review and confirmation both verify the digest of the full ordered headers and cell values.

The work table tracks each source’s original byte count. Admission reserves those bytes against the uploader’s 256 MiB allowance under the writer lock. Each editor holds an independent one-hour lease on the same blocks. Closing the final lease releases the data. The queue cleans expired sources, including abandoned reservations. Its executable jobs use their own immutable rows after approval. Reconnecting partway through a validation response requires a fresh review.

### Resuming a browser transfer

For delimited text, flat JSON arrays or JSON Lines above 256 KiB, the browser hashes the complete file in fixed-size parts. The server binds its opaque transfer handle to the current site, owner, normalized source description, byte count and ordered SHA-256 digests. It reserves the original size against the same upload allowance as a multipart source. Each accepted part uses a unique database ordinal. Requests may safely replay an acknowledgment or reopen the same file from a new tab. Changing the bytes or parsing settings starts a distinct transfer. The database stores the binary parts as base64 for portability. The quota measures original input bytes.

Finalization verifies every part and runs the regular streaming parser before granting an editing lease. The sealed source keeps its original parts as its backing storage. Both review and approval stream and verify these bytes again. A lost final response returns the same lease for the same edit attempt. Independent editors share the immutable data. A failed final parse releases malformed input. Unfinished transfers expire after an hour of inactivity. No client disk path or public uploads directory is involved.

## Resuming the validation response

Stream clients can request checkpoints. Every 25 source rows WordPress signs the current private plan digest and cursor with a separate purpose string. A resume request supplies that cursor and proof. The server rebuilds the prefix under the current user and site, including schema, source, options, existing record state and cross-row identity checks. It sends subsequent rows only after the proof matches. Normal admission recomputes the full review independently.

The wizard keeps complete comparison pages and the last checkpoint in memory. After a disconnect it drops unconfirmed rows. Changing the source or mapping invalidates the checkpoint, as does a server-reported conflict. A lost final summary can be requested again from the last checkpoint. This saves retransmission of previously acknowledged comparisons. The server still validates the prefix on each reconnect, and a tab reload clears the retained pages.

The JSON array reader frames one object at a time across byte blocks. It tracks string quotes and escapes, then uses the flat-object decoder shared with JSON Lines. This preserves numeric tokens, enforces a consistent set of fields, and detects duplicate names and malformed tails. Native Pods definition JSON begins with an object and keeps its separate 4 MiB review path. The wizard checks the envelope before selecting the upload transport.
