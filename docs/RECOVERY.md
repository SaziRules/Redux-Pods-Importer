# Import history and recovery

Each administrator has a private history on each site. WordPress stores the journal header and row snapshots in non-autoloaded site options. New jobs store archived receipts and approved rows in indexed site tables. Browser source sessions and foreground approvals expire after one hour. An approved background job retains its immutable rows until completion, discard or history removal. History holds up to 20 started imports per owner until explicitly forgotten. A full history blocks the next import before it writes. Each history entry can include sensitive mapped values. Restrict access to site database backups accordingly.

## Edit or delete an import

Choose **Edit import** in History to rename a job or reopen its setup. New jobs retain typed field assignments and options. A cached source opens as an independent editing copy. After expiry, use the saved column names to edit the mapping, options and rules. Choose **Attach source file** to supply the rows for a new review. Large command-line imports also keep their headers for this editor. Earlier jobs can be renamed and configured from their destination and a replacement source. A running job can be renamed immediately. Choose **Stop job and edit configuration** to stop remaining rows before changing its setup.

Use **Save import settings** in Field mapping to retain changes without writing to posts. A separately reviewed execution creates a new job linked to the original. Revision checks prevent one editor from silently replacing another editor’s settings. Editing preserves prior receipts and recovery snapshots.

Choose **Delete import** in the list or details, read the confirmation, then choose **Confirm delete**. For a running job the confirmation also stops remaining work. Deletion removes the selected job, its private setup, execution plan, receipts and snapshots. WordPress records and independently reviewed revisions remain available. After an interrupted transfer of a large delimited or JSON Lines file, choose the same file and delimiter and select **Upload and preview**. An intact part survives a lost response or browser restart. WordPress checks the original bytes before mapping and again during validation. Temporary source sessions expire after one hour. Large uploads share private blocks across editing sessions. Replacing the final copy in the wizard releases the source blocks. An approved background job keeps its own rows if the source expires.

## When the browser disconnects

Open Import History and select the import. A completed row has its CSV row number, post ID, slug and outcome. Resume a running job from its saved cursor while its source and plan are available. Submitting an older cursor returns the latest saved progress. A future cursor is rejected. Approving a replacement plan on the same source revokes its earlier plan, and clearing a session stops remaining work while preserving history.

The importer records each row's intent and before image before invoking any content writer. An interrupted journal identifies the row and operation whose outcome is uncertain. Inspect the saved snapshot, actual WordPress fields and native Pods values. Re-run preflight on remaining rows only after establishing which values were persisted. An import that fails while creating a draft may leave a draft identifiable by its requested slug or by the post ID in the error message. Retain that record for review.

## Roll back an entire import

In **History**, inspect a completed or stopped import and choose **Review entire import for rollback**. The review covers every committed receipt, including earlier pages. It counts eligible updates, live updates, created drafts, receipts that require individual inspection and rows with no remaining change. The original import cursor determines the last committed receipt on a stopped import.

Choose whether to include live updates or move eligible imported drafts to WordPress Trash. Review the final selected count and confirm **Start background rollback**. WordPress cron processes selected rows in reverse source order after the browser closes. **Refresh history** shows the confirmed count. **Stop background rollback** keeps completed restorations and cancels further work. A new review can select the remaining eligible rows.

Each restore repeats the native permission, identity, storage and dependency checks. A new conflict stops the run. An uncertain native save leaves a pending row for inspection and verification. Previously excluded receipts require a new review before a worker can act on them. Individual and page actions remain available after the background rollback stops. Existing safeguards apply to all three workflows.

## Recover a partially updated record

In **Import History**, inspect the pending row and choose **Review interrupted fields**. The table shows the current native value of each mapped field and whether it matches the original value, matches the reviewed import or conflicts with both. Review is available for an existing record interrupted during import or rollback. The original identity, schema and edit permissions must still match.

A signed review expires after fifteen minutes. **Confirm field recovery** restores only the eligible fields still at the reviewed value. A live record requires separate consent. A conflict in any mapped field blocks the entire operation. This path supports reversible core, scalar Pods and Yoast fields with sufficient original storage evidence. A one-way relationship or Media Library selection can qualify when its checkpoint identifies the original storage configuration and every enabled representation agrees on the ordered IDs. A split selection, changed configuration or older checkpoint without this evidence requires individual inspection. If the worker stops during recovery, refresh the comparison. Once all fields match their logical and physical before-images, confirmation can finish the receipt without writing content.

Recovering an interrupted import records the row as `aborted` and stops its remaining work. Recovering an interrupted rollback marks the original update receipt as restored. The receipt audit independently checks the original values in both cases. Previously completed rows retain their own receipts.

If WordPress or Pods reports an error after starting an existing-record write, History records the error and stops the job. Inspect that error row and choose **Review failed update**. The same field comparison and live-record consent apply. Recovery keeps the original error message, checks the original values, and updates the existing receipt at its original cursor. Older failed receipts without a recorded native write and errors during preparation require individual inspection.

## Verify an interrupted draft creation

In **Import History**, inspect the pending row. When WordPress recorded an identifiable creation, the panel shows the original draft ID. Compare its fields, select the verification checkbox and choose **Verify created draft**. The importer checks the original ID, type, draft status, slug, schema, permissions, relationship targets and each expected field. A successful check records one creation receipt. Foreground jobs stop. A background job with retained rows waits for separate approval to continue. Repeating the check returns the same receipt. A partial write, missing identity or replaced identifier requires manual review. A matching slug alone cannot establish that this import created the draft.

The importer adds one private random identifier in `_rpi_creation_id` to new drafts when that key is available. It saves the WordPress post ID and original metadata row ID in the private journal during insertion. The identifier stays on the post if its history is deleted, and contains no source values or job credentials. The importer respects existing and registered site metadata. Older drafts can qualify through an existing complete creation fingerprint. Moving a draft to Trash additionally requires the full fingerprint captured during the original import. Verifying an early interruption cannot supply that fingerprint later.

## Continue a recovered background import

If the worker stopped during a create or update, open the import and verify its pending row. The worker holds subsequent approved rows even after the original file and review session expire. History shows how many rows remain. Select **Continue remaining rows** after checking the count and granting any fresh live-record approval. Each remaining row goes through its original identity, permission and field checks at execution. A later edit can stop the job with an error receipt.

Choose **Stop remaining rows → Stop import and keep history** to discard the saved work while retaining the interrupted row or verified receipts for inspection. Older jobs whose queued rows have already been removed require a new review of the outstanding rows.

## Restore one verified update

Complete or stop the import. Select an updated row marked eligible for rollback and confirm the operation. Published, private and scheduled posts require separate live-record approval. Restoration covers mapped core title and excerpt, previously populated non-unique scalar Pods text, paragraph, WYSIWYG, website, email and phone fields, and previously populated supported Yoast fields. Every mapped field must qualify. The importer checks the schema fingerprint, current edit permission, post ID/type/slug/status and all mapped after-values before restoring; it reads the restored values back afterward. If another editor has changed a mapped value, the row requires review.

Drafts with older receipts, unproven failed rows and unsupported operations require manual recovery. Older snapshots keep their original eligibility. New snapshots distinguish absent and present-empty metadata, capture physical numeric representations, and permit supported one-way relationships after checking the original target identities and permissions. Unique Pods fields retain manual recovery. Retrieve the before and intended values from history, compare with the actual record, then use a fresh reviewed import, native editor or staging backup as appropriate. Restore cannot reverse site-specific hook side effects or an external service. Coordinating editors and taking a verified backup remain necessary for staging tests. An interrupted rollback keeps its snapshot for inspection and disables automatic retries.

In **Import details**, choose **Review rollback for this page** to check up to 50 receipts. The review identifies eligible updates, recoverable drafts, conflicts and previously restored rows. Drafts start deselected. Select the updates to restore and confirm the selection. Live records require the additional live-record confirmation. Each approved row is checked again against its snapshot immediately before its restore. The batch stops on a conflict or an unacknowledged response. Reopen the page to see which rows WordPress has restored.

The import ID appears in the details panel and can be used with WP-CLI. A revision also shows its original import. When the original history still exists, **Inspect original import** opens it.

## Undo a draft creation

For a completed import or stopped job, inspect the created row and choose **Move draft to Trash**, or select the draft in the page rollback review and confirm. WordPress Trash retention must be enabled. Core can restore a trashed item until the site's normal Trash retention expires. Deleting the import history is a separate action.

The importer checks the original created ID and slug, schema, edit and delete permissions, post fields, raw metadata, revisions, assigned terms and outgoing Pods relationships. Children, attached files, comments, navigation menu references and incoming Pods links block the move. A changed draft, a receipt without the original fingerprints or a site using custom Pods relationship storage needs individual review. Third-party tables, hyperlinks and external references can require separate inspection. The site-scoped lock coordinates importer requests. Custom save hooks and independent writers still run under WordPress.

If a worker stops while moving the draft, inspect the pending row. **Retry moving unchanged draft to Trash** checks the original draft again. **Verify draft in Trash** checks its retained content and native Trash markers and updates only the receipt. Partial native transitions need individual review.

## REST operations

All endpoints use the existing admin capability, session owner and WordPress REST nonce. History tokens are 40 hexadecimal characters. CSV row numbers are integers, including the header as row 1.

| Operation | Request | Result |
| --- | --- | --- |
| POST execute | token, cursor (zero based), confirm=true, allow_live boolean | done, stopped, cursor, total, results, pending |
| GET history | no parameters | jobs, newest first |
| GET history | token, optional row | job details and optional scoped snapshot |
| POST partial-review | token, row | current native values, field classifications and an expiring approval for eligible recovery |
| POST partial-restore | token, row, approval, expires, confirm=true, allow_live boolean | restored receipt and verified original mapped values |
| POST rollback | token, row, confirm=true, allow_live boolean | updated job details |
| POST discard | source or plan token | discard source/plan and stop active job |
| POST forget | terminal job token, confirm=true | erase saved journal and snapshots, revoke execution plan |

Mutating journal operations use a site-scoped MySQL/MariaDB advisory lock. If another importer holds it, retry the same cursor after the active request completes. A lost database session releases this lock. An unfinished journal stays interrupted. This design requires a single primary database session, and compatible support for GET_LOCK and RELEASE_LOCK. Database read/write splitting, SQLite, proxies that multiplex connections and persistent application connections need separate qualification. The lock coordinates importer requests only. [MySQL locking functions](https://dev.mysql.com/doc/refman/8.0/en/locking-functions.html)

The local PHP state-machine checks exercise consent, ownership, retries, stale plans, partial writes, read-back and recovery through in-memory adapters. They can be run with `php tests/recovery.php`. WordPress, Pods and cross-process database behavior require the integration suite.

## Upgrading to 0.4.0-alpha.1

Previously staged plans without a review signature cannot advance. Inspect the saved history and any pending intent first. If earlier rows already ran, resolve their status from receipts and native values, then upload only the remaining rows and validate again. Loading an exported mapping restores assignments; an operator still reviews current values and separately approves any live updates.

## Reconciling an interrupted restore

Import History can verify a manually restored row. Open its pending rollback, compare each mapped field with the before image, then choose **Verify restored row**. WordPress checks the owner, record identity, permissions, schema and every saved value before marking the restore complete. The check writes only the journal. If any field differs, the operation stays interrupted. Import requests for an uncertain create or update remain stopped with their original intent for inspection.

On file-backed WordPress SQLite, the importer holds an OS file lock alongside the database for the duration of the operation. A second worker returns a conflict immediately. Process death releases the file descriptor. All workers must share the same database file and lock-capable volume. On MySQL and MariaDB the importer uses the existing database connection lock.

The background worker quarantines a pending job when its WordPress user no longer exists and leaves the private recovery records in place. Other owners continue processing. If execution stops between recording background consent and queueing the first row, Import History exposes the start action again.

Confirmed history removal revokes execution first and marks the journal as being removed. Each request clears up to 128 existing snapshot options for the selected owner and job. The history screen requests subsequent batches automatically. If the browser closes, reopen the entry and confirm removal to finish it. Content restoration is disabled during removal.

For an interrupted existing-record update, choose **Inspect pending row**, compare the saved and native fields, and select **Verify updated row**. New snapshots retain the normalized value expected for each mapped field. Verification checks identity, schema, live consent, current permissions, native values and reference targets. An exact match adds one receipt. A background queue with retained rows waits for explicit continuation. Other jobs stop for review of the remaining rows. A mixed result keeps the intent pending. Repeating verification leaves the cursor intact. External save hooks require separate inspection. An unproven draft identity cannot be reconciled through this action.

### Interruption while preparing a row

From alpha.16 the importer saves the original field values before marking a row as potentially written. A worker killed before or during this first checkpoint leaves the previous cursor intact. The next worker repeats the checks against the original approval and resumes if the row still matches. An intervening edit stops the row with an error receipt. History exposes a snapshot only after its row has a durable intent or result. Interruptions at or after the intent still use the explicit verification workflow.
