=== Redux Pods Importer ===
Contributors: reduxmarketing
Tags: pods, csv, importer, custom post types
Requires at least: 6.5
Requires PHP: 8.0
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Local-first tabular import, selective export and package transfer workspace for meta-backed Pods custom post types.

== Installation ==
1. Activate the Pods Framework and optionally Yoast SEO on your WordPress site. Target compatibility is verified against Pods 3.3.9.2. Test against a staging clone or verified backup before updating live records.
2. Upload this archive in Plugins > Add New > Upload Plugin. Activate Redux Pods Importer and open Import / Update in its WordPress admin menu.
3. Choose a delimited file, flat JSON, JSON Lines, XML or XLSX. The available formats depend on the host PHP extensions. A named HTTPS feed can also be provisioned on the site.
4. Select the destination, configure mappings and rules, and inspect the signed review. Explicitly approve live updates. Use Import History to monitor a background job or recover supported existing fields.
5. After verifying an interrupted background import, choose Continue remaining rows to release its saved work. Confirm any live updates again. A changed destination stops the job at that row.
6. Open Pods Explorer to export selected fields to CSV, TSV, JSON Lines, JSON or XML with status, date, author and title filters. The same file formats and saved export presets are available through WP-CLI.

7. To recreate Pods on another installation, choose Download in Import History. In Import / Update on the destination, upload the .pods.zip file, review the definitions, create missing Pods, then review and import the included record sets in the displayed order. For a package with Media Library originals, review the files and their destination parents, then confirm the additions or reuse before importing the records. Use Restore circular relationships to review and apply deferred links after the records exist.

8. To create empty Pods with their field groups and settings, upload pods.json from the History package, or a definitions-only JSON export from Pods Migrate Packages. Review the fields, confirm creation and then choose your records file.

9. If streamed validation disconnects, select Resume validation in the same tab. WordPress verifies the retained comparisons and continues from the last confirmed group of 25. A changed source or earlier record requires fresh validation.

== Scope ==
Browser and WP-CLI imports of delimited text, flat JSON arrays and JSON Lines accept up to 64 MiB, 20,000 records, 200 columns and 500,000 data cells. Browser uploads also obey the WordPress site limit. For delimited text, flat JSON arrays and JSON Lines over 256 KiB, reselect the same file and delimiter after a connection loss to resume verified parts for up to an hour. XML, XLSX and single-table ZIP files retain the 4 MiB, 1,000-row and 50,000-cell limits. New records are drafts. Recovery restores eligible existing field values after a conflict check. History can move a verified, unchanged import-created draft to WordPress Trash after separate consent. For an interrupted creation, History can verify the original draft identity and every reviewed value. New drafts can carry a private random creation identifier. A changed or referenced draft, a partial write or an unproven identity requires individual review. MySQL/MariaDB uses connection-owned named locks. WordPress file-backed SQLite uses a process-owned database-volume lock.

Qualify custom save hooks, hosted database proxies, Yoast indexing and Elementor template rendering on a staging clone before live client updates. WordPress supplies React and Dashicons. The ZIP includes the Redux emblems, Geist variable font and license.
