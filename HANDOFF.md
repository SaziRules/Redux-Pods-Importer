# Redux Pods Importer handoff for Claude or Antigravity

**Completed on 21 December 2026 · Released `1.0.0`.** The clean-site Miracle Plumbing `.pods.zip` package restoration and full native readback passed on an initially empty WordPress 7.2 + Pods 3.3.9.2 + Yoast 29.0 + SQLite site (**3 native Pod definitions, 28 groups, 133 fields, 85 drafts, 4,645 matched record cells, 140 destination parent links across all three stores and 595 Yoast metadata values**). Version `1.0.0` (`dist/redux-pods-importer-1.0.0.zip`, 43 files, SHA-256 `3310413c153c00d1f032c93f515e6c62ce328e1ff47078aaa7f6917b4347e9de`) also resolves the four remaining `engine.php` validation edge cases and passed the disposable WordPress integration, crash recovery, standalone PHP, JSDOM and Apple WebKit suites. Historical Dec 16 context is retained below.

---

*Historical note (16 December 2026):* The next acceptance task was to finish verifying the Miracle Plumbing History download on an initially empty WordPress site after the stopped child import committed **60 of 70** records.

## What is on develop

| Commit | Delivered and tested |
| --- | --- |
| `a964da7` · 0.5.0-alpha.36 | Flat JSON record arrays stream through browser uploads, resumable transfers, configured feeds and durable jobs. WP-CLI reviewed a 61.9 MB, 20,000-row file under a 128 MiB PHP limit. A smaller native import and rollback verified exact decimal storage and preservation of the existing post body. |
| `bbe1f2f` · alpha.35 | Interrupted validation resumes from a signed checkpoint in the same tab. A real PHP worker stopped after 50 of 1,005 rows. The remaining 955 comparisons and final approval matched an uninterrupted review. |
| `14401c9` · alpha.34 | Uploading native Pods **Migrate Packages** JSON creates empty Pod definitions after confirmation. An independent native export reproduced all 133 Miracle Plumbing fields across 28 groups. |
| `4807572` · alpha.33 and earlier | History downloads combine complete native definitions and supported record values in a `.pods.zip`. Related records use destination IDs resolved from slugs. Package tests covered missing Pods, circular links, referenced local media and cross-site restore. |

The local installer is `dist/redux-pods-importer-0.5.0-alpha.36.zip`. All 43 files matched the Redux Labs plugin and the disposable test installations. SHA-256 is `5a4308e4873c87f43eb5cc3c18ffc777ac089501049274a01bd35a9041ac7dca`. Rebuild from this checkout with `python3 scripts/package.py`. The alpha.35 and alpha.36 milestones were integrated locally. [Implementation report](docs/IMPLEMENTATION-REPORT.md) · [Test evidence](docs/TEST-RESULTS.md)

## The stopped clean-site test

WordPress 7.2, Pods 3.3.9.2, Yoast 29.0 and PHP 8.2.29 ran against a dedicated SQLite database. The receiving site started without any custom Pods. Upload preview left the content tables unchanged. Confirmation created Services (47 fields), Service Areas (41) and Area Services (45). The harness explicitly selected same-name package columns, including the canonical URL and Yoast destinations that require operator selection.

| Record set | Journal at stop | Independent evidence |
| --- | --- | --- |
| Services | 5 of 5 completed | All 285 packaged values matched on re-export. |
| Service Areas | 10 of 10 completed | All 510 packaged values matched on re-export. |
| Area Services | 60 of 70 committed | 60 drafts and 120 physical relationship rows were present. Last receipt was source row 61. The journal reported no pending row. The remaining 10 drafts and the full child comparison are outstanding. |

The child journal retained the status `running` after the test processes were stopped. Sixty acknowledged records is the restart cursor. The 120 physical rows are a count. Verifying that every relationship points to the intended destination parent is part of the final readback.

**Use the approved 85-record package for this test.** Keep the unmatched service `sewer-cleaning-jetting-services` and its ten children excluded. Preserve the existing published service ID 1411 and its permalink. The separate 96-record archive documents the LocalWP imports.

## Files for the next operator

On the maintainer’s Mac the repository is `/Users/sazi/Desktop/Dev/Redux Pods Importer`. Its sibling folder `../Miracle Audit/` contains the following private files. Keep the checkpoint, client content, SQL and receipts outside Git and external CI.

| File in Miracle Audit | Purpose |
| --- | --- |
| `2026-12-16 - Paused package acceptance.zip` | Durable copy of the stopped test database, lab configuration, SQLite driver, acceptance scripts, completed parent receipts’ job references and readback logs. The database copy passed SQLite integrity checking and the ZIP passed a member-by-member comparison for the captured files. |
| `Miracle Plumbing - Approved staging records.pods.zip` | Exact input for the 5 services, 10 areas and 70 children. SHA-256 `6be625c27eeab1d10d1e8b56b06704f5232544e9877a74e52779ec5ccd1d21ae`. |
| `Miracle Plumbing - Pod definitions.json` | Standalone definitions. Its decoded content matches the approved ZIP’s `pods.json`. |
| `Miracle Plumbing - LocalWP integrity audit.md` | Read-only audit of the original 96 records. Includes the identity exception, Yoast rendering differences and the observed Elementor metadata change. The numbered evidence files are beside it. |

The acceptance checkpoint ZIP has SHA-256 `b91c534c749eba984f716c5c1238839bce69992a3019027c3851bb24705e102a`. Its `checkpoint.json` includes the database and original package hashes. It holds the disposable database only. The original LocalWP export remains a separate private file.

## How to continue when work resumes

1. Inspect the **Area Services** history as the original disposable administrator, `labadmin`. The original test directory is `/private/tmp/redux-wp-lab.1WUEaV/alpha36-arrays/clean-package`, with the WordPress root under `site/`. Work against a disposable copy. On a rebuilt receiver, unpack the private checkpoint into a fresh directory and supply matching WordPress core, Pods, Yoast, the importer and the Twenty Twenty-Five theme. Keep the included site configuration, SQLite drop-in, driver and database together. The saved site disables WP-Cron and external HTTP. The captured ZIP was checked offline. Booting a receiver from that ZIP is still unverified.
2. If the original foreground approval is still valid, continue the owner's **existing** child job through the authenticated execute route at its saved cursor. The original operator is the owner of the foreground job. The request takes its token, the stored cursor and explicit confirmation. Use the cursor returned by each receipt. [Execute handler](includes/rest.php) · [Disposable authenticated request helper](tests/integration/rest-client.php) At completion, the readback harness expects the completed child job token in a private `mp_area_service.done` beside the two parent markers. Keep identifiers inside the disposable environment. The saved `roundtrip.php` starts each unfinished record set with a new create-only review and expects *every* row to be new. Running that script again against the partly populated database cannot resume the child job.
3. If the foreground approval has expired, use a **fresh empty disposable site** for the complete clean-site acceptance run. Keep the stopped database as evidence. Set up the same active plugins, lab configuration and local environment marker. Create the administrator `labadmin` when installing the new WordPress database. Put just the two saved harness scripts in a fresh working directory with no prior `.done` files. Set `harness_dir` to that new directory and place the disposable WordPress installation in its `site/` subdirectory. From the repository root use the LocalWP PHP 8.2.29 CLI. The import script reads the approved staging file by its absolute path on this Mac. The readback script uses that same file for its independent comparison.

   ```sh
   php_bin="$HOME/Library/Application Support/Local/lightning-services/php-8.2.29+0/bin/darwin/bin/php"
   export RPI_DISPOSABLE_SQLITE="$harness_dir/site"
   "$php_bin" "$harness_dir/roundtrip.php" run &&
     "$php_bin" "$harness_dir/readback.php"
   ```

4. Record the full readback in the test ledger only after it passes. The expected result is **3 native definitions, 28 groups, 133 fields, 85 drafts, 4,645 matched record values, 140 destination parent links and 595 Yoast metadata values**. The readback checks native Pod exports, both relationship metadata representations, the Pods relationship table, and Yoast’s getter. Preserve discrepancies and the data that produced them for review. [Recovery procedures](docs/RECOVERY.md)

## After the package test

The earlier backed-up staging test verified five published service updates, ten draft areas and seventy draft children, including their 140 links. That test started from a populated backup. The interrupted run above tests recreating everything on an empty site. The owner confirmed that public page templates for these records have yet to be built. The historical LocalWP audit and the staging results describe their respective datasets. [Staging and audit evidence](docs/RELEASE-ACCEPTANCE.md)

The next release qualification includes the current candidate on MariaDB and authenticated Chromium, live HTTPS feed transport, hosted crash and rollback checks, and investigation of the callback associated with the unrelated Elementor metadata change. The pinned synthetic suite runs with `RPI_BROWSER=1 ./tests/integration/run.sh` on a Docker Compose host. Preserve the approved Redux visual design, scoped WordPress admin UI, native field APIs, signed review and rollback safeguards. Continue independent implementation of benchmark workflows on feature branches integrated into `develop`. The parity register identifies the open export, scheduling, media, source, transformation and adapter work. [Parity register](docs/FEATURE-PARITY.md) · [Roadmap](docs/ROADMAP.md) · [Engineering audit](docs/AUDIT.md)
