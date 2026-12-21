# Redux Pods Importer

**1.0.0 · Pods import, selective export and portable package transfer.** A self-contained WordPress admin plugin from Redux Marketing for importing tabular content into meta-backed Pods custom post types, exporting filtered records and recreating Pods, records and referenced media across installations. Verify site-specific hooks, hosted database proxies, Yoast indexing and Elementor templates on a staging clone before live client updates. [Implementation report](docs/IMPLEMENTATION-REPORT.md) · [Test results](docs/TEST-RESULTS.md) · [Acceptance report](docs/RELEASE-ACCEPTANCE.md)

All six importer screens suppress WordPress announcements, update nags and promotional panels. The native WordPress sidebar and toolbar remain available beside the Redux workspace. Upload, mapping, history and settings share a blue-to-red gradient and compact controls. [Desktop upload](docs/screenshots/upload-desktop.jpg) · [Mobile upload](docs/screenshots/upload-mobile.jpg) · [Field mapping](docs/screenshots/mapping-desktop.jpg)

## Install and try a file

1. Activate Pods on your local WordPress site. Yoast SEO is optional. The initial Pods target is 3.3.9.2.
2. For a fresh installation, upload `dist/redux-pods-importer-1.0.0.zip` under **Plugins → Add New → Upload Plugin** and activate it. In a development checkout, use the source directly. WordPress serves the bundled JavaScript and CSS on the next page load. WordPress provides React. The ZIP includes the Redux emblems, the Geist variable font and its license.
3. Open **Redux Pods Importer → Import / Update**. Drop a local UTF-8 CSV, TSV or delimited TXT, upload a ZIP with one such file when supported, or download the two-row **Sample CSV**. Easy mode groups delimiter settings under **CSV options**. Advanced mode shows the selector inline. Preview the parsed rows before choosing a destination.
4. Choose **Create new only**, **Update existing only** or **Update or create**, then select the destination Pod. Confirm the matching field and blank-cell behavior. New posts are drafts. Existing records retain their IDs, slugs and publication statuses.
5. In **Visual mapping**, drag a source column onto a destination, or select a column then activate the assignment control for the field. Search the source palette, change sample records or use **Compact table** to edit the same mappings with dropdowns. Open **Mapping templates** to save or reload column assignments. A template is tied to the destination Pod and checks field types and source headers. It contains no record samples or approval. Use **Field rules** for ordered transformations and row filters. **Format calendar date** takes an explicit input and output format. **Join another column** joins populated values with your separator. **Fill blank from another column** retains an existing zero. **Saved presets** retains typed assignments, exclusions, import options and rules for this user and site. Run **Validation** to inspect row-level warnings and field differences.
6. Confirm the reviewed plan in **Import**. Published, private and scheduled updates require a second approval. If a reviewed input has changed, validate again. Progress advances as WordPress acknowledges each row. **Results** offers record links and a downloadable report. Choose **Run in background** to continue through WordPress cron, or use **Schedule this import** to specify the earliest start time in your displayed time zone. A paused job retains its schedule. **Import History** offers Preview, Edit, Download and Delete from left to right. It shows receipts and provides pause, resume, stop and recovery controls. Choose **Edit import** to rename it or change its settings. After the source expires, you can edit its saved columns and attach a file when ready to validate. **Save import settings** retains your changes. Running the revision requires a fresh review and creates a linked receipt history. For several updates, choose **Inspect import → Review rollback for this page**, select eligible rows and confirm. To undo a creation, select its draft and approve moving it to WordPress Trash. Drafts are deselected when the review opens. **Delete import** removes the selected job and recovery snapshots after confirmation. Its WordPress records stay on the site. [Recovery and retention](docs/RECOVERY.md)

In **Pods Explorer**, select a destination and open **Export records**. Choose the column order and labels, select an **Import run** or apply status, author, title and date filters, and save CSV, TSV, JSON Lines, JSON or XML. Use **Saved export presets** to save or reapply a column set, filter and file format for the current Pod. An import-run export reads current records in source order. It includes successful creations and updates whose receipts are still active. Restoring a row invalidates earlier download cursors. A preset referring to a deleted import requires a new selection. Direct file saving streams each page. Other browsers support downloads up to 32 MiB. New IDs added after the first page are excluded. Existing records reflect their values when read. Spreadsheet files escape formula prefixes. JSON Lines retains literal values.

### Recreate Pods and records on another site

In **Import History**, use **Download** on a completed import with retained created or updated records. The resulting `.pods.zip` includes the current native Pods definitions, every field group and field, and the current importable values of those records. Referenced records in supported Pods travel in separate data sets. Inside the archive, `pods.json` uses the native Pods **Migrate Packages** format. Keep the ZIP intact for the Redux records workflow.

On the destination, activate Pods and Redux Pods Importer, open **Import / Update**, upload the ZIP and inspect the field list. Choose **Create missing Pods and continue**. Matching definitions can be reused. A conflicting definition or a name already used by WordPress blocks setup. Review the parent data sets first. After an import finishes, **Return to package records** opens the next data set. New records start as drafts. Relationships use slugs to find the destination IDs. Canonical URLs and ambiguous Pods/Yoast destinations still require explicit mapping.

To create empty Pods, upload **pods.json** from the archive or upload a definitions-only JSON export from **Pods → Migrate Packages**. Redux lists every included field and asks you to confirm the missing definitions. After creation you can upload a CSV for those Pods. A combined History ZIP includes both definitions and records.

For circular links, import the record sets in the displayed order. The package lists any deferred fields under **Restore circular relationships**. Once the records exist, select **Review relationships** for the listed Pod, review the original slug-to-field assignments and approve the updates. Each pass has its own History and rollback. A cycle made entirely of required fields needs existing targets. When all targets already exist, **Targets already exist** offers the complete rows in one review.

History packages can include up to 256 local Media Library originals referenced by supported Pods file fields. After preparing the definitions, choose **Review Media Library changes**. Review each filename, whether WordPress will add or reuse it, and its destination parent. If the original parent is missing, supply an existing destination post ID. Confirm the files, then review the records. A matching uploads path and SHA-256 digest can reuse an attachment. A same-name file with different bytes stays in place. Rolling back record fields restores the previous selections and leaves confirmed files in the Media Library. Older packages with path-only references need a matching destination attachment.

The package carries supported field values and native Pod definitions, including fields absent from the original CSV. Supported originals include common raster images, PDF, plain text and selected audio and video types permitted by the receiving site. WordPress regenerates image metadata. Elementor layouts, site settings, featured images and publication state fall outside the record payload. Unsupported active definition options are identified during review. The ZIP obeys the site upload limit and a 64 MiB ceiling across definitions, records and files. It supports up to 20,000 records, 200 columns per data set and 500,000 cells.

### Audit an existing import

Run `wp redux-import audit IMPORT_ID --user=ADMIN` to inspect a completed or stopped import owned by that administrator. The command prints one JSON object per committed receipt and a summary. It checks the current record, mapped fields, recorded reference targets, their ordered IDs in every enabled Pods relationship store, available scalar storage fingerprints and published Yoast index fields. Restored updates use the saved before image. A trashed creation needs its original draft fingerprints. The report identifies skipped rows, schema changes and unavailable historical evidence. Use `--offset` and `--limit` for a range, or `--strict` for a nonzero exit on differences or incomplete verification. Live records reflect the time each row was read. A full before-and-after site audit also requires the original source and a pre-import backup.

### Check published Yoast output

Published imports verify mapped metadata and report any missing or different Yoast index fields in their row receipts. Inspect one published record with `wp redux-import seo-index POD POST_ID --user=ADMIN`. A targeted refresh requires `--refresh --review-hash=HASH` from the same administrator’s current review. Yoast must allow indexing for the site. The command verifies the resulting index. Check the rendered page separately for template or cache effects.

### Large local imports with WP-CLI

Use an administrator account and a JSON configuration such as the following. The command-line reader supports up to 64 MiB, 20,000 records, 200 columns and 500,000 data cells per delimited file, flat JSON array or JSON Lines file. Use `.json` for an array of objects, or `.ndjson` and `.jsonl` for one object per line. JSON files take their column order from the first record. Blank lines in JSON Lines are ignored. Every record must have the same fields. The same identity, permissions, schema and field checks apply to each row.

```json
{"pod":"your_pod","mapping":{"post_name":"slug","post_title":"title"},"options":{"mode":"create","match_by":"post_name","preserve_blank":true}}
```

```sh
wp --user=operator redux-import review records.csv --config=mapping.json > review.jsonl
wp --user=operator redux-import queue records.csv --config=mapping.json --review-hash=REVIEW_DIGEST --confirm
```

To use settings saved in Import History, pass `--from-import=IMPORT_TOKEN` in both commands. The review binds the current configuration revision to the file and checks the destination field types. Review every row and the final summary before supplying its digest. Add `--allow-live` only for approved changes to published, private or scheduled content. Use `--run-at=2027-01-15T10:30:00Z` to specify an earliest UTC start. Once queued, the immutable rows continue through WordPress cron. Import History shows the job and its paged receipts. Review files contain record data and belong in private storage.

### Export files with WP-CLI

Run these commands as the administrator who owns the export preset. The first command lists the IDs and names for that Pod. The second streams the selected records to a private local file. Supply a new filename on a filesystem supporting hard links. The file becomes available at that name once the export succeeds.

```sh
wp --user=operator redux-import export-presets your_pod
wp --user=operator redux-import export your_pod records.xml --preset=PRESET_ID
```

Alternatively use `--config=export.json` with the same columns, filters and format as Pods Explorer. JSON and XML preserve literal text and column labels. CSV and TSV apply spreadsheet formula protection.

```json
{"columns":[{"key":"post_name","label":"Slug"},{"key":"post_title","label":"Title"}],"filter":{"status":"draft"},"format":"xml"}
```

### Connected HTTPS feeds

A site administrator can provision named feeds in a site plugin. The wizard offers **Fetch a connected feed** when at least one valid connection exists. The file enters the same preview, mapping and approval process as a local upload. Supply the final HTTPS URL. The endpoint must return a complete uncompressed HTTP 200 response within the source size limit. Delimited text, flat JSON arrays and JSON Lines feeds share the 64 MiB, 20,000-row and 500,000-cell streaming limits and the site upload cap. Import History retains the connection ID and file SHA-256. Optional `bearer` and `sha256` values belong in the server configuration.

```php
add_filter('rpi_https_sources', static function (array $feeds): array {
    $feeds['inventory'] = [
        'label' => 'Inventory',
        'url' => 'https://feeds.example.org/inventory.jsonl',
        'format' => 'jsonl',
    ];
    return $feeds;
});
```

## Data contract

- **Existing media.** Map a supported Pods file field to an existing attachment ID or its exact Media Library URL. Separate gallery entries using the chosen relationship delimiter. Eligible attachments already have readable parents. The importer checks Pods file type and count rules, retains the parent and featured image, and records the prior selection for rollback.
- **Excel workbooks.** Open an XLSX and choose a visible worksheet and header row. The preview preserves text including leading zeros, rich string text and ordinary numeric digits. Convert computed cells, formatted numbers and numeric dates to literal values first. Use an unmerged, consecutive table. ZIP and DOM support are required. Connected XLSX feeds can specify a server-side `worksheet` and integer `header_row`.
- **Structured files.** Use a flat JSON array, JSON Lines (.jsonl or .ndjson), or XML with a records root and record children. XML requires XMLReader. Each record must contain the same distinct field names. Null JSON values become blank cells. Numeric tokens retain their original digits. Use JSON Lines exports for literal spreadsheet-independent text.
- **CSV.** UTF-8 with optional BOM, comma/semicolon/tab delimiters, quoted multiline values and doubled quotes. TSV always uses tab. ZIP requires PHP ZipArchive and one unencrypted table at the archive root. Delimited files, flat JSON arrays and JSON Lines support 64 MiB, 20,000 rows, 200 columns and 500,000 data cells in the browser and CLI. The WordPress upload limit also applies in the browser. Above 256 KiB, reselect the same file and delimiter after a disconnect and choose **Upload and preview**. WordPress resumes verified parts under your account for up to an hour. XML, XLSX and single-table ZIP files retain the 4 MiB, 1,000-row and 50,000-cell limits. Import parents before children.
- **Mapping.** Exact machine names, normalized names, field labels and recognized aliases. Ambiguities remain available for manual selection. Core writing is limited to title and excerpt, plus slug on new drafts. Existing post bodies, publication statuses, featured images, Elementor data and unrelated fields are outside the write destinations.
- **Pods.** Supports ordinary text, paragraph, WYSIWYG, decimal, currency, email, website, phone, boolean and post relationships. Numeric fields accept decimal strings that the native Pods field encoder preserves under the current field precision and locale. Rich text passes through WordPress’s safe HTML filter. Field/group restrictions, conditional logic, repeats, bidirectional and custom-query relationships are excluded. Static required defaults are available for new drafts. Other required configurations can block the row.
- **Identity.** Slug, scoped post ID, or a configured unique nonrepeatable text, email or phone field. Existing ID and permalink changes are blocked. Relationships resolve by numeric post ID, exact slug, then exact title. The field’s target, selection limit, allowed statuses and current user's read permission are checked. Enable draft selection on the relationship field when using draft parents.
- **Yoast.** Seven allowlisted destinations cover title, meta description, keyphrase, canonical URL, Open Graph title and description, and breadcrumb title. Canonical requires a manual mapping and an absolute HTTP(S) URL without credentials. A canonical value is metadata and does not modify routing. Client-specific indexing and rendered output require verification.
- **Privacy.** Source and plan transients have a one-hour lifetime. Persistent history stores mapped before/intended/after values in private per-user options. Use **Remove import history** to remove those snapshots. No telemetry or external content processing is shipped.

In Import History, **Review entire import for rollback** checks every committed receipt. Choose whether to include eligible live updates and created drafts, confirm the selection and close the browser. WordPress cron processes the run and History reports confirmed restorations. [Whole-import recovery](docs/RECOVERY.md#roll-back-an-entire-import)

For sources with more than 25 records, supported browsers receive validation rows as WordPress checks them. If the connection drops after 25 rows, select **Resume validation** in the same tab. WordPress rechecks the retained rows, then sends comparisons from the last verified checkpoint. Changing the mapping or a previously reviewed record requires a fresh review. A complete summary and signed approval are required before import. Field comparisons open from the validation table. The JSON review remains available for existing clients.

## Limits for this candidate

In Import History, **Review interrupted fields** compares the current values on a partially updated record with its original and reviewed values. A separately confirmed recovery restores eligible fields, verifies the complete before-image and records the outcome. For an interrupted import this also stops the remaining rows. Failed native updates also offer **Review failed update** on their error receipt. Recovery preserves the original failure message. For new relationship checkpoints the review verifies each enabled Pods storage representation and the original target permissions. Disagreement within a single relationship blocks recovery. A later editor change blocks recovery. [Recovery guide](docs/RECOVERY.md)

The importer coordinates its own writes with a connection-scoped MySQL/MariaDB lock. An external editor, a save hook or another plugin can still modify content. Snapshots and read-back detect some conflicts. WordPress and Pods writes span several operations, so a failure may leave a partial row or draft. Rollback restores supported updates and can move an eligible import-created draft to WordPress Trash. History can verify an interrupted creation against its recorded draft identity and every reviewed field. For a retained background queue, **Continue remaining rows** resumes the original approved work after separate confirmation, including fresh live-record consent. Moving it to Trash requires the original completed creation snapshot, unchanged native data and a dependency check. Hosted database proxies, custom field hooks, large file throughput, full browser accessibility, Yoast indexing and Elementor rendering require qualification on the intended installation.

## Development

| Purpose | Entry point |
| --- | --- |
| Audit and implementation priorities | [Engine audit](docs/AUDIT.md), [interface audit](docs/UI-REDESIGN.md), [feature parity](docs/FEATURE-PARITY.md), [roadmap](docs/ROADMAP.md) |
| Source and REST design | [Architecture](docs/ARCHITECTURE.md) |
| Fast checks | `php tests/sources.php`, `php tests/smoke.php`, `php tests/engine.php`, `php tests/recovery.php`, `php tests/integration/check-fixture.php` |
| Real WordPress and optional Chromium suite | [Disposable runner](tests/integration/README.md) |
| UI regression checks | [Browser and React test instructions](tests/ui/README.md) |
| Build | `python3 scripts/package.py` |
| Release history | [Changelog](CHANGELOG.md) |

The original handoff, client-shaped acceptance sequence and historical results remain in [PRD.md](PRD.md), [docs/ACCEPTANCE.md](docs/ACCEPTANCE.md) and [docs/TEST-RESULTS.txt](docs/TEST-RESULTS.txt). Use generated fixtures in development. Keep client content and credentials outside this repository.
