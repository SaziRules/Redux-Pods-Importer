# Redux Pods Importer

**0.2.0-alpha.1 · disposable-site evaluation.** A self-contained WordPress admin plugin from Redux Marketing for importing CSV content into existing, meta-backed Pods custom post types. The release qualification and staging gates are open. [Test results](docs/TEST-RESULTS.md) · [Acceptance report](docs/RELEASE-ACCEPTANCE.md)

## Install and try a file

1. On a disposable WordPress installation, activate Pods. Activate Yoast SEO if the CSV contains SEO fields. The initial test target is WordPress 6.8.3, PHP 8.2, MariaDB 10.11.11, Pods 3.3.9.2 and Yoast SEO 25.8.
2. Upload `dist/redux-pods-importer-0.2.0-alpha.1.zip` in **Plugins → Add New → Upload Plugin**, then activate it. To build the ZIP from source, run `python3 scripts/package.py`. The plugin contains its fonts and assets and uses WordPress’s bundled React.
3. In **Redux Importer → Import workspace**, choose a CSV, delimiter and destination Pod. **Pods explorer** lists field groups, types, defaults and relationship targets. The target must have meta storage and the account must have administrator and relevant post capabilities.
4. Review the source preview and suggested mappings. Choose create-only, update-only or upsert, choose the identity, and set blank handling. Draft creation requires an unused normalized slug and a title. For updates matched by ID or a unique field, the existing slug is retained. A provided ID must belong to the selected post type. Blank IDs may create drafts in a creation mode.
5. Run preflight and expand the field changes. A blocked row prevents the batch from starting. Review and approve the plan, then separately approve updates to published, private or scheduled records. Execution advances one row per request and stops on the first error.
6. Download the CSV report and inspect the fields in Pods. Open **Import history** for saved results, interruption details, supported rollback and retention controls. See [recovery and retention](docs/RECOVERY.md).

## Data contract

- **CSV.** UTF-8 with optional BOM, comma/semicolon/tab delimiters, quoted multiline values and doubled quotes. Limits per file are 4 MiB, 1,000 rows, 200 columns and 50,000 data cells. Split larger files and import parents before children.
- **Mapping.** Exact machine names, normalized names, field labels and recognized aliases. Ambiguities remain available for manual selection. Core writing is limited to title and excerpt, plus slug on new drafts. Existing post bodies, publication statuses, featured images, Elementor data and unrelated fields are outside the write destinations.
- **Pods.** Supports ordinary text, paragraph, WYSIWYG, decimal, currency, email, website, phone, boolean and post relationships. Rich text passes through WordPress’s safe HTML filter. Field/group restrictions, conditional logic, repeats, bidirectional and custom-query relationships are excluded. Static required defaults are available for new drafts. Other required configurations can block the row.
- **Identity.** Slug, scoped post ID, or a configured unique nonrepeatable text, email or phone field. Existing ID and permalink changes are blocked. Relationships resolve by numeric post ID, exact slug, then exact title. The field’s target, selection limit, allowed statuses and current user's read permission are checked. Enable draft selection on the relationship field when using draft parents.
- **Yoast.** Seven allowlisted destinations cover title, meta description, keyphrase, canonical URL, Open Graph title and description, and breadcrumb title. Canonical requires a manual mapping and an absolute HTTP(S) URL without credentials. A canonical value is metadata and does not modify routing. Client-specific indexing and rendered output require verification.
- **Privacy.** Source and plan transients have a one-hour lifetime. Persistent history stores mapped before/intended/after values in private per-user options. Use **Remove import history** to remove those snapshots. No telemetry or external content processing is shipped.

## Limits for this candidate

The importer coordinates its own writes with a connection-scoped MySQL/MariaDB lock. An external editor, a save hook or another plugin can still modify content. Snapshots and read-back detect some conflicts. WordPress and Pods writes span several operations, so a failure may leave a partial row or draft. Automatic rollback is limited to supported updates with matching snapshots. Hosted database proxies, custom field hooks, large file throughput, full browser accessibility, Yoast indexing and Elementor rendering require qualification on the intended installation.

## Development

| Purpose | Entry point |
| --- | --- |
| Audit and implementation priorities | [Audit](docs/AUDIT.md), [roadmap](docs/ROADMAP.md) |
| Source and REST design | [Architecture](docs/ARCHITECTURE.md) |
| Fast checks | `php tests/smoke.php`, `php tests/engine.php`, `php tests/recovery.php`, `php tests/integration/check-fixture.php` |
| Real WordPress and optional Chromium suite | [Disposable runner](tests/integration/README.md) |
| UI regression checks | [Browser and React test instructions](tests/ui/README.md) |
| Build | `python3 scripts/package.py` |
| Release history | [Changelog](CHANGELOG.md) |

The original handoff, client-shaped acceptance sequence and historical results remain in [PRD.md](PRD.md), [docs/ACCEPTANCE.md](docs/ACCEPTANCE.md) and [docs/TEST-RESULTS.txt](docs/TEST-RESULTS.txt). Use generated fixtures in development. Keep client content and credentials outside this repository.
