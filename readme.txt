=== Redux Pods Importer ===
Contributors: reduxmarketing
Tags: pods, csv, importer, custom post types
Requires at least: 6.5
Requires PHP: 8.0
Stable tag: 0.2.0-alpha.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Local CSV import workspace for configured, meta-backed Pods custom post types. Development alpha for evaluation on a disposable WordPress installation.

== Installation ==
1. Install WordPress, the Pods Framework and optionally Yoast SEO on the disposable site. The initial compatibility target is Pods 3.3.9.2.
2. Upload this archive in Plugins > Add New > Upload Plugin. Activate Redux Pods Importer and open Redux Importer in the admin menu.
3. Choose a Pod and CSV, inspect suggestions, review field changes, approve the import and verify results through Pods. An explicit approval is required to update published, private or scheduled content.
4. Open Import history to inspect the result, recover supported existing fields or remove stored snapshots.

== Limitations ==
CSV files support up to 4 MiB, 1,000 data rows, 200 columns and 50,000 data cells. New posts are drafts. Restricted or conditional field configurations and bidirectional relationships require manual handling. Automatic rollback covers only supported updates to existing records. Created drafts and partial rows require manual review. MySQL/MariaDB connection-level named locks are required.

The WordPress integration, live browser and backed-up staging acceptance gates are open. The plugin needs no Node server. All interface assets are bundled; font licences are in assets/fonts/.
