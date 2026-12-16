# Redux Pods Importer implementation and test report

16 December 2026 · Version `0.4.0-alpha.1` · Branch `develop` · Commit `e7833c7`

The development ZIP passed an end-to-end import on a fresh WordPress installation. It updated six existing published records, created 90 drafts, and preserved the six original post IDs. A separate PHP process read back 4,292 Pods field values, including all 160 expected parent links. Signed-in Chromium users also completed the import and downloaded its report at desktop and phone widths. Production sign-off remains open for cross-process crash recovery and a backed-up staging run. [Packaged acceptance run](https://github.com/SaziRules/Redux-Pods-Importer/actions/runs/48886549115) · [Release criteria](RELEASE-ACCEPTANCE.md)

The [current implementation and test report](IMPLEMENTATION-REPORT.md) covers subsequent milestones and the private staging run.

## What an administrator can do

| Stage | Implemented behavior |
| --- | --- |
| Upload | Choose or drop a local UTF-8 CSV, TSV or delimited TXT file, or download a two-row sample. The preview shows headers and sample records. The parser supports an optional byte-order mark, quoted multiline cells, doubled quotes, and comma, semicolon or tab delimiters. With PHP ZipArchive, it can read one unencrypted table at the root of a ZIP. The file and expanded table are each limited to 4 MiB, with up to 1,000 data rows, 200 columns and 50,000 data cells. |
| Configure | Select a writable, meta-backed Pods custom post type and choose create only, update only, or update-or-create. Match by normalized slug, post ID within the chosen type, or a configured unique, nonrepeating text, email or phone field. Blank cells preserve existing values by default. Required fields constrain clearing, and supported literal defaults can satisfy requirements on new drafts. |
| Map fields | Start with suggestions from machine names, normalized names, labels and aliases. Ambiguous matches stay available for manual assignment. Search source columns, inspect sample values, filter destination groups, override a suggestion or exclude a field. Drag, keyboard and touch assignment share the same mapping as the compact dropdown table. |
| Reuse a mapping | Download and reload a versioned JSON template containing the destination Pod, typed assignments, source column names and exclusions. Loading checks the current headers, field types and relationship configuration before replacing assignments. Templates omit source rows and approval. Applying one requires a fresh review. |
| Validate and approve | Review proposed creates, updates, skips, blocked rows, live-record warnings and field-level before/after values. Validation returns a signed review. Staging the import requires a matching review for that user, source, mapping, options, schema and record state. Published, private and scheduled updates require a separate confirmation. |
| Import and inspect results | WordPress processes one row per request. Each acknowledged result supplies the row number, record ID, slug, status and message. The interface shows progress, outcome totals, recent activity, record links and filterable results. The downloadable CSV escapes spreadsheet formula prefixes. |

The six admin screens are **Import / Update**, **Dashboard**, **Pods Explorer**, **Import History**, **Settings** and **System Status**. The dashboard shows discovered schema counts and recent jobs. Explorer exposes field definitions and groups. Settings save Easy/Advanced mode and import defaults per user and site. System Status shows runtime diagnostics. WordPress owns the sidebar, toolbar and mobile drawer. The plugin supplies its own responsive workspace, original Redux emblems, illustration and local Geist font, using the React runtime bundled with WordPress. [Operator guide](../README.md) · [Architecture](ARCHITECTURE.md) · [Interface and screenshots](UI-REDESIGN.md)

## What the importer writes and protects

| Destination | Write behavior and limits |
| --- | --- |
| WordPress posts | Creates drafts and can set their slug. Updates can change the title and excerpt. Existing records retain their ID, type, slug and status. The importer leaves the body, featured image, Elementor data and unrelated metadata outside its write set. Unchanged rows skip the save. |
| Pods custom fields | Discovers configured groups and fields. Writes text, paragraph, WYSIWYG, number, currency, email, website, phone, boolean and supported post relationships through Pods. Rich text passes through WordPress’s safe HTML filter. Numeric review rejects values the installed Pods encoder would round or reinterpret. Restricted or conditional fields, repeaters and unsupported storage or relationship configurations are excluded. |
| Relationships | Resolves a parent by ID, exact slug or exact title within the configured target. Checks status, read permission, multiplicity, duplicate selections and selection limits. Missing or ambiguous parents block the row. The operator imports parents before children. |
| Yoast SEO | When Yoast is active, administrators can map the SEO title, meta description, focus keyphrase, canonical URL, Open Graph title, Open Graph description and breadcrumb title. Canonicals require manual mapping and an absolute HTTP(S) URL without credentials. Changing that metadata preserves the existing permalink. |

The REST API uses the signed-in WordPress session, a valid nonce, administrator capability and site/user ownership checks. The server validates destinations and mappings, blocks different source identities that resolve to the same post, and rechecks permissions, identity, schema and mapped values before writing. After a save, it reads values back through WordPress or Pods before acknowledging the row. [Data contract](../README.md) · [REST and execution design](ARCHITECTURE.md) · [Implementation audit](AUDIT.md)

### History and recovery

- **Retry and resume.** The importer takes a site-scoped database lock and records the row’s intended changes and before-values before the first write. A repeated request for an acknowledged row returns saved progress. A future cursor is rejected. A running job can resume while its source and plan are available. An uncertain write leaves an intent for inspection.
- **Restore.** An eligible existing row can be restored when all mapped fields qualify and its current identity, schema and values match the saved result. Coverage includes core title and excerpt, previously populated non-unique Pods text-like fields, and previously populated supported Yoast fields. Restoration reads the values back and requires separate consent for live records. New drafts, partial rows, relationships, ambiguous empty metadata and interrupted restores require manual reconciliation.
- **Retention.** Source and executable plan expire after one hour. Each administrator can retain up to 20 started imports per site, with mapped before, intended and after values in private history. A full history blocks a new import before it writes. Discarding a session preserves its history. Explicit removal deletes the saved job and snapshots. [Recovery contract](RECOVERY.md)

## What passed

### Local checks repeated on 16 December

| Check | Result |
| --- | --- |
| Source formats and parser/mapping | 8 source-format and 18 parser/mapping checks passed. Cases covered real ZIPs, invalid archive layouts, expanded size, BOM, multiline quotes, malformed rows, ambiguous mappings and the 1,000-row boundary. |
| Import engine and recovery | 33 engine and 52 review/recovery checks passed with in-memory adapters. Cases included duplicate targets, required and blank values, stale reviews, live consent, changed records, read-back failure, partial drafts, cursor replay, interrupted intents, snapshot access and removal. |
| Native numeric codecs | 24 additional checks passed using installed Pods number/currency code and in-memory records. The runner also repeats the 33 engine checks. It exercised precision, rounding, locale changes and disabled encoders. |
| Admin registration and preferences | 36 assertions passed using installed WordPress menu code and isolated user settings, including screen registration, asset scope, permissions and saved preferences. |
| Offline bulk fixture | The real CSV and mapping helpers handled 28 groups, 133 fields, 96 records and 160 parent references across three generated schemas. |
| Distribution | All 21 entries in the local plugin ZIP passed the archive integrity check and matched the checkout byte for byte. The local ZIP and CI build both produced SHA-256 `96bbdd9e5a9834e4269f385a9057f4328e364ed3123f7a7c58d281e3a16d5115`. |

The earlier release record also reports syntax checks on 30 PHP and eight JavaScript files and identical output from two independent builds. The ZIP bundles the plugin and licensed local assets. [Test ledger](TEST-RESULTS.md) · [Packaging script](../scripts/package.py)

### Installed Redux Labs clone

The recorded read-only probe used WordPress 7.2 and Pods 3.3.9.2. It found 47 service fields in 10 groups, 41 service-area fields in eight groups, and 45 localized-service fields in 10 groups. All 133 were exposed and supported. Across six existing services it made 282 native scalar reads and matched all six IDs with zero blocked rows. Both child destinations were empty. The probe left the existing records untouched. [Clone discovery results](TEST-RESULTS.md)

Two separate checks exercised writes inside database transactions on this clone.

- A synthetic draft completed read-only review with zero SQL writes, a signed update to a Pods text value, native read-back, replay of the same request, and restoration of the original value. Its ID, slug, status, body, Elementor fixture and unrelated metadata survived.
- A generated parent-first import updated six seeded drafts, created ten area drafts and 80 localized drafts, and verified 4,292 field values including 160 parent IDs through Pods. The transaction rollback left zero fixture posts. A signed-in Chrome session also discovered three Pods, saw HTTP 403 for an invalid nonce, and uploaded a TSV whose read-only update review correctly skipped one row. [Recorded native and browser results](TEST-RESULTS.md) · [Local test harness](../tests/integration/README.md)

### Fresh installation and browser acceptance

GitHub Actions installed the candidate ZIP on WordPress 6.8.3, PHP 8.2.29, MariaDB 10.11.11, Pods 3.3.9.2 and Yoast SEO 25.8. The job passed activation without Pods, deactivation, and reactivation with Pods and Yoast. Authenticated HTTP tests exercised multipart upload, ownership, signed review, live-update consent, scoped ID and unique-field matching, required and role-restricted fields, and native currency read-back. Preflight preserved the content tables. A published title was updated, its completed request replayed, and its prior value restored after separate approval. [CI job and logs](https://github.com/SaziRules/Redux-Pods-Importer/actions/runs/48886549115/job/150341761161) · [Integration suite](../tests/integration/README.md)

| CI fixture | Database result |
| --- | --- |
| Six published courses | All six updated under their original IDs and slugs. Published status, bodies, featured-image references, Elementor metadata and unrelated metadata were preserved. |
| Ten campuses and 80 offerings | All 90 were created as drafts. Each offering resolved to its intended course and campus. A missing parent blocked the separate negative test before a write. |
| Independent verification | A new PHP process checked the committed records through Pods. All 4,292 custom field values matched, including 160 parent IDs. WordPress metadata reads also confirmed the expected Yoast descriptions. |
| Desktop and mobile Chromium | Signed-in users completed the six-step wizard, confirmed by keyboard, updated a record and downloaded its CSV report at 1280 and 375 px. Earlier attempts exposed problems in the test’s login and mobile-menu checks. The final run followed the visible native Import link and passed both widths. |

Separate interface fixtures passed 12 React DOM cases across plain and pretty REST URLs and 18 native WebKit cases across 1280, 820 and 375 px. These used generated REST responses to exercise all six screens, a 133-field destination, both mapping views, template acceptance and rejection, blocked relationships, interruption, retry, filtered reports and recovery controls. The fixtures also exercised folded desktop navigation and the mobile drawer. [Browser test coverage](../tests/ui/README.md) · [Historical results](TEST-RESULTS.md)

## Delivery history

| Version | Milestone |
| --- | --- |
| `0.1.0-alpha` | Established the original CSV importer and offline checks. The supplied files accounted for 133 custom-field mappings and 96 source rows. |
| `0.2.0-alpha.1` | Added scoped identity matching, field-level differences, native read-back, per-owner history, replay-safe progress, bounded rollback and reproducible packaging. |
| `0.3.0-alpha.1`–`alpha.4` | Delivered the six admin screens and guided workflow, read-only review and confirmation, responsive dashboard, visual and compact mapping, receipt-based results, and native WordPress desktop and mobile navigation. |
| `0.4.0-alpha.1` | Made signed review mandatory for staging, blocked duplicate resolved targets, validated native numeric precision, added TSV/TXT/single-table ZIP intake and typed mapping templates, and qualified the packaged workflow on fresh WordPress and Chromium. |

The original handoff recorded offline parsing and mapping. Later releases added verification against records saved in WordPress. [Changelog](../CHANGELOG.md) · [Original test log](TEST-RESULTS.txt)

## Remaining qualification and product scope

1. **Crash recovery is the next engineering test.** Interrupt separate PHP and database sessions during create, update and rollback. Exercise lock contention and restart, then use the saved intent and native values to verify that recovery cannot apply the same row twice. The existing tests establish replay after acknowledgement and supported restoration. Process death during a write is still open. [Recovery test plan](ROADMAP.md)
2. **Staging acceptance is pending.** Begin on an authorized, backed-up clone with one existing-record update. Verify its ID, slug, mapped fields and protected content before the full parent-first sequence. Check actual Elementor rendering and Yoast indexing and rendered metadata, alongside field and relationship read-back. [Staging sequence](ACCEPTANCE.md)
3. **Compatibility and usability have remaining checks.** Manual screen-reader use, additional device/browser combinations, memory and latency near the file limits, site-specific save hooks and alternate database connection setups need qualification. The plugin declares WordPress 6.5 and PHP 8.0 minimums. The runs above establish the specific versions exercised. [Release backlog](ROADMAP.md) · [Compatibility evidence](TEST-RESULTS.md)
4. **Broader platform work is planned.** Named server-side presets, selective content export, durable pause/resume, XML/JSON/Excel, transforms, remote sources, scheduling and migration tools remain on the roadmap. Planned destinations include users, terms, media, other field plugins and WooCommerce. [Feature register](FEATURE-PARITY.md)
