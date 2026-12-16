# Redux Pods Importer implementation and test report

16 December 2026 · Version `0.5.0-alpha.36` · Local development candidate

Alpha.36 adds flat JSON arrays to the streaming browser, WP-CLI and connected-feed readers. Large data arrays support resumable uploads and durable background imports. The native Pods JSON definition workflow stays available in the same file picker. [Large-file acceptance](TEST-RESULTS.md)

Alpha.35 lets an operator resume a disconnected validation in the same tab. The server revalidates the prefix, compares its signed checkpoint and sends the remaining rows. A final whole-source review signature still controls admission. [Native and browser tests](TEST-RESULTS.md)

Alpha.34 accepts native Pods definition JSON in the upload wizard. A definition-only upload previews all groups’ fields, creates missing compatible Pods on confirmation and returns to file selection for a later records import. [Native schema acceptance](TEST-RESULTS.md)

Alpha.33 adds original files to History packages for supported Pods media fields. A separate review identifies new and reusable attachments and their destination parents. Record rollback restores the previous native selection. [Package acceptance](TEST-RESULTS.md)

Alpha.32 identifies circular links while decoding package rows. It preserves required fields in the record pass and offers a signed update-only review for optional links that need destination IDs. The relationship pass has its own receipt and supports native row rollback. [Package acceptance](TEST-RESULTS.md)

Alpha.31 downloads native Pod definitions and record data together from Import History. A fresh WordPress installation recreated all three fixture Pods and 133 fields from the downloaded archive. The browser then imported both records, preserving HTML and resolving the parent to its new ID. The three Miracle Plumbing package inventories were checked privately against the post-import database export. [Acceptance details](TEST-RESULTS.md)

Alpha.30 admits large connected CSV, TSV, TXT and JSON Lines files using the same private storage and signed review as uploaded files. A completed import keeps its source connection ID and file digest.

Alpha.29 adds a centered startup indicator and a direct report download from each Import History row.

Alpha.28 corrects verification of an imported draft after WordPress moves it to Trash. The importer now checks the native Trash slug using the truncation function supplied by the installed core. The same check applies when an operator verifies an interrupted move.

Alpha.27 adds resumable browser transfers. A reselected file resumes from its acknowledged parts. A sealed source supplies the same verified bytes to validation and approval. In a disposable WordPress admin, WebKit recovered a lost acknowledgment and completed a 17-part file with one transmission per part. A separate worker completed the five-row approved job and preserved the original post ID, slug and body.

Alpha.26 extends browser uploads of delimited text and flat JSON Lines to the CLI row, byte and cell ceilings, subject to the WordPress upload limit. The installed plugin reviewed 1,005 CSV records, rejected damaged cached data before approval, and completed the approved run after releasing the upload. A second run in the WordPress admin used WebKit to select a CSV larger than 4 MiB, validate it and start a separate background worker. [Test results](TEST-RESULTS.md)

Alpha.25 streams browser validation above 25 source records. It checks the full row sequence and final summary before enabling approval. The mapping screen reports progress as rows arrive. On 240 existing WordPress records with about 21 MB of field comparisons, peak PHP memory measured 80,216,064 bytes for the stream and 113,967,104 bytes for the JSON response. Both transports produced identical rows and signatures.

Alpha.24 adds whole-import rollback to History. WordPress checks each receipt during review, keeps the signed selection after the browser closes, and restores selected rows in reverse source order. Live updates and moving eligible created drafts to Trash require separate consent. An editor conflict or uncertain native write stops the worker. [Recovery guide](RECOVERY.md#roll-back-an-entire-import)

Alpha.23 extends interrupted update recovery to coherent one-way relationship and Media Library selections. An interruption within a single relationship can split its storage representations. That row remains available for inspection. The native preflight on a write-blocked copy of the LocalWP database confirmed both parent selections for all 80 area services. All rows required zero updates.

Alpha.22 checks each configured physical relationship store during receipt audits. This covers ordered Media Library selections as well as parent relationships. The updated read-only command checked all 160 real parent links against three storage representations and matched the independent CSV audit.

Alpha.21 adds **Import run** to Pods Explorer and saved export presets. The shared export service reads source receipts in bounded pages, selects successful records and checks current WordPress permissions and identity. WP-CLI uses the same selection.

Alpha.20 extends field recovery to native failures returned by a save hook after a write starts. History keeps the original error receipt and verifies the restored values.

Alpha.19 adds a signed, per-field recovery review for interrupted existing-record imports and rollbacks. It checks native values and physical storage, requires fresh live-record consent, and verifies the entire original row before finalizing the receipt. [Recovery guide](RECOVERY.md)

The alpha.18 ZIP passed the 33-stage fresh WordPress and SQLite suite and the native WebKit History workflow. The approved private staging population passed. All six original published service identities survived. The importer updated five matched services and created ten draft areas and seventy draft children. The operator excluded the unmatched service source row and all ten children that referenced it. The public site received no test writes. [Staging evidence](RELEASE-ACCEPTANCE.md)

The separate read-only LocalWP audit covers all 96 source rows and the user’s actual three completed imports. All 160 native parent links matched. The report records differences in editorial identity, stored GUIDs, rendered SEO, source coverage and one Elementor entry. The five public service detail pages rendered only the title in their main region. All 63 selected passages were present in native fields. The site owner confirmed the page templates have yet to be built, which accounts for the title-only main regions. Alpha.15 adds raw post identity preservation and per-record Yoast index review and refresh. [LocalWP evidence](RELEASE-ACCEPTANCE.md)

Large-file WP-CLI review and background admission now accept flat JSON Lines. A native test imported the one included row from 1,005 records after removing the source. A separate WP-CLI binary run reviewed 20,000 excluded records in a 61,797,780-byte file under a 128 MiB PHP memory limit. [Qualification results](TEST-RESULTS.md)

WP-CLI can now audit completed import receipts against current native values without changing history or posts. On the independently restored local export, the new command checked 4,843 recorded field values across all 96 rows, reproduced the five published index notices and identified ten older rows with a different schema signature and no stored physical baseline. [Receipt audit and acceptance](RELEASE-ACCEPTANCE.md)

## Managing an existing import

Open **Redux Pods Importer → Import History**. From left to right, the eye previews the import, the pencil edits it, the down arrow downloads the portable Pods ZIP, and the neutral trash icon opens deletion confirmation. The receipt CSV remains available inside Preview. Hover or focus a control to see its label. Escape dismisses the label. Jobs with no receipts have their download action disabled. On phones the actions sit together below the import details. **Edit import** reopens the saved configuration. You can rename the job, save mapping and rule changes, and supply a new file for a separately reviewed run. **Delete import** removes that job’s receipts and recovery snapshots after confirmation. Its WordPress records and separate revision histories remain available. A WebKit run with native WordPress admin markup and authenticated REST dispatch exercised this sequence and verified the result against the database. [Recovery and retention](RECOVERY.md)

The importer now retries rows interrupted during preparation before a native content writer starts. A disposable WordPress database confirmed that a later edit stops the retry and that the previous receipt remains intact. [Crash qualification](TEST-RESULTS.md)

## When WordPress stops during creation

History can identify a draft created before a worker stopped and verify the actual values against the reviewed row. A successful check records the original draft ID once. An incomplete Pods or SEO write, replaced identifier or missing original identity stays pending. Verification at an early checkpoint grants no Trash eligibility. Background jobs retain the subsequent approved rows after a crash. The operator can grant fresh consent to continue after the verified row or discard remaining work and keep the receipts. [Recovery guide](RECOVERY.md)

## Undoing an imported draft

A completed creation can be moved to WordPress Trash after explicit selection in History. WordPress retains the same post ID and mapped values. The importer checks native post fields, builder and other metadata, terms, revisions and Pods relationships and refuses a changed or referenced draft. An interrupted worker can retry an unchanged draft or verify one that already reached Trash. Legacy creations without the original fingerprints still require individual recovery. [Recovery guide](RECOVERY.md)

## Operator evidence

The Desktop screenshot shows the Service Areas validation screen with ten rows and 52 source columns. The review proposed ten creations, zero updates, zero skips and zero blocked rows. The Desktop CSV then recorded ten creations for source rows 2–11, with ten distinct IDs and slugs. The user verified the fields in WordPress. A separate run on the private backup read back all 465 mapped area values. The screenshot and client CSV remain outside the repository.

## Implemented functionality

| Area | What an operator can do | Verification |
| --- | --- | --- |
| Redux workspace | Use the six native-admin screens and the upload, configure, map, validate, import and results workflow. Work without unrelated WordPress notices and promotional panels. Map by drag, keyboard or compact table, inspect sample rows and use per-account settings. | All six sections exercised in WebKit at desktop, tablet and phone widths. Authenticated Chromium exercised importing, reports and editing and deleting the saved import at desktop and mobile widths. |
| Discovery and identity | Discover existing Pods groups and fields, use mapping suggestions with confidence labels, and match by exact slug, scoped post ID or eligible unique field. Create drafts or update matched records after signed review. | Redux Labs exposed 133 configured fields in 28 groups. Tests cover duplicate target IDs, changed schemas, live approval, blank handling, required fields, numeric precision and protection of unrelated content. |
| Sources | Read CSV, TSV, TXT, one-table ZIP, flat JSON, JSON Lines, constrained XML and a selected XLSX worksheet. Retrieve an administrator-provisioned HTTPS feed into a private source snapshot. | Native imports preserve typed values. Workbook tests cover header selection, shared and inline strings, formulas and unsupported formats. The HTTP transport fixture checked redirects, transfer bounds, digest and temporary-file cleanup. |
| Mappings and presets | Save typed mappings and explicit exclusions. Apply ordered transforms and row filters, convert explicitly formatted calendar dates, join values and fill blanks from another column. Preview their effects and retain skipped-row receipts. | Native tests check header and type compatibility, owner isolation, revision conflicts and stored values after transformation. |
| Processing | Start a reviewed foreground import or a durable WordPress cron job. Choose a one-time start in the wizard or WP-CLI. Pause, resume or stop a job. Stream larger delimited sources through WP-CLI and keep approved records and receipts individually addressable. | A 63.3 MB source with 20,000 rows completed after removal of its file. In 101 separate worker processes, the alpha.9 ZIP created the two selected drafts and recorded 19,998 filtered rows. A fresh read verified all 20,000 receipts and both 3,120-character fields. Signed plan admission took 96 seconds on this host. The earlier 1,100-row fixture completed in 55 independent worker runs. File bounds are 64 MiB and 20,000 rows in WP-CLI, and 4 MiB and 1,000 rows in the wizard. |
| Recovery and retention | Edit or delete an existing import from History. Edit columns, mappings and rules after source expiry. Supply a file to run a separately reviewed, linked revision from the wizard or WP-CLI. Review up to 50 receipts at a time, select eligible updates and restore their recorded fields. Conflicts and created drafts are identified separately. Inspect private intent records and snapshots and verify restored values. The importer can also certify an interrupted existing update against each reviewed native field. Preserve physical metadata presence, precise numeric values and eligible relationships. Remove private history in bounded, resumable batches. | Forced worker termination during create, update, rollback and acknowledgment of a skipped row. Mixed restoration was refused, contention and replay were checked, and a sparse 20,000-row journal was erased without disturbing its neighbor. |
| Media | Map single and multiple Pods file fields to eligible existing Media Library IDs or exact URLs. Retain order and recover the previous selection. | Two native schemas passed. Attachment bytes, parents and featured images survived import and rollback. |
| Exports | Choose column order and labels, filter by import run, date, author, title and status, and download CSV, TSV, JSON Lines, JSON or XML. WP-CLI streams the same formats to a local file from a configuration or a saved preset. Stream pages with stable ID bounds and permission checks. Pods Explorer also saves typed columns, filters and format as named export presets. | Native REST exports reopened without changes in JSON and XML. WP-CLI exported 111 records across three pages in each of five formats. Browser fixtures verified streamed bytes, escaping and spreadsheet formula protection. |
| Elementor and Yoast | Retain existing permalinks and builder data. Update supported Yoast fields using native save hooks. | Five matched service routes, twenty Elementor widget outputs and fifteen Yoast title, description and canonical checks passed on the private clone. An SEO-only native update and rollback refreshed the provider index. |

## Database and release evidence

The staging clone restored 60 tables and 16,808 rows from the immutable Redux Labs backup. Native checks covered 264 mapped values on the five matched services, 465 area values and 3,555 child values, including 140 parent links. The excluded published service retained its original row and non-cache metadata. Standard post, page and Elementor template content passed preservation checks. Rendering generated normal Elementor cache entries. The backup lacks a published service template placing the four tested dynamic fields. [Acceptance report](RELEASE-ACCEPTANCE.md)

The synthetic three-destination fixture separately exercises six updates and ninety creates with 4,292 native values, including 160 relationships. The real WordPress 7.2 lab runs PHP 8.2.29, Pods 3.3.9.2, Yoast 29.0 and the WordPress SQLite integration. The alpha.9 ZIP passed all 27 stages on a fresh installation with a disk-backed database, including background scheduling, selective rollback and crash recovery. Alpha.11 passed all 28 fresh-install stages on the local WordPress 7.2 database. The published alpha.9 ZIP passed on WordPress 6.8.3, PHP 8.2.29 and MariaDB 10.11.11 with Pods 3.3.9.2 and Yoast 25.8. Authenticated desktop and mobile Chromium exercised native HTTP upload, review, execution, report download, editing and deletion. The packaged SHA-256 matched the local build. [GitHub acceptance run](https://github.com/SaziRules/Redux-Pods-Importer/actions/runs/49803778299) [Test ledger](TEST-RESULTS.md)

The installed Ultimate CSV Importer Free 9.3.4 workflow and the documented premium feature catalog supplied the comparison. Premium-only workflows remain separately identified in the register. Open areas include internally split relationship storage and draft creations without durable identity, recurring imports and scheduled exports, binary XLS, remote media acquisition, additional connection types, additional WordPress field and content adapters, WooCommerce, and full-site migration and restore. [Feature-by-feature register](FEATURE-PARITY.md) · [Roadmap](ROADMAP.md)
