# Architecture

The plugin registers one capability-gated WordPress admin screen and loads its assets only on that screen. The distributable contains PHP, static JavaScript/CSS, the three supplied logo sizes and licensed Geist/JetBrains Mono fonts. WordPress supplies React through `wp.element`. Keeping this boundary preserved the existing admin integration and avoided a separate frontend deployment.

## Import path

1. **Discover.** `includes/schema.php` loads each permitted custom post type’s Pods definition, checks meta storage and reads the configured custom fields. Native object properties and aliases are excluded from the Pods writer. A descriptor carries destination key, type, group label, required/default information, match eligibility and relationship configuration. Restricted configurations return an unsupported descriptor.
2. **Ingest and map.** `includes/csv.php` accepts bounded UTF-8 input from PHP’s verified multipart temporary upload. The parser validates quoting, width and field counts before storing rows. `includes/mapping.php` reserves exact headers first and declines collisions across headers or destinations. Manual choices are revalidated on the server.
3. **Plan.** `includes/engine.php` identifies records inside the selected type, applies blank/required rules, resolves relationships and generates mapped before/after values. An approved plan includes identities, the schema fingerprint and the original relationship inputs. Preflight writes session state only. A replacement preflight revokes the previous plan for that source.
4. **Execute.** `includes/rest.php` accepts the plan token and expected cursor. The journal serializes importer requests. Before a row writes, it saves the row intent and snapshot. The engine checks capabilities, target identity, current status, modified time, mapped values, required preserved fields and relationships. Draft creation and mapped title/excerpt updates use WordPress post APIs. Configured custom fields use native Pods save with arbitrary custom fields disabled. Yoast uses an explicit metadata allowlist.
5. **Verify and recover.** The engine compares the persisted result to the planned values. The reader uses WordPress raw core fields, allowlisted SEO metadata and native Pods raw fields/relationship IDs. The journal stores progress and results before acknowledging a row. Old cursor requests return recorded progress. Unexpected process termination leaves the outstanding intent visible. See [the recovery contract](RECOVERY.md).

## REST contract

Routes use the `redux-importer/v1` namespace, WordPress cookie authentication, `X-WP-Nonce` and the `manage_options` capability. All tokens are keyed to the current site and user. Browsers use the server-provided REST root for pretty or plain permalinks.

| Route | Input | Response |
| --- | --- | --- |
| GET pods | None | Available names, labels and storage |
| GET schema | Pod, optional source token | Descriptors alone, or descriptors plus mapping and reasons |
| POST upload | Multipart CSV and delimiter | Source token, name, row count, headers and first two rows |
| POST preflight | Source token, Pod, destination-to-header map and options | Plan token, create/update/skip counts, blocked/live counts and per-row changes |
| POST execute | Plan token, expected integer cursor, confirmation and live approval | Saved cursor, results, done/stopped state and pending intent |
| GET history | Optional token and CSV row | Owner’s jobs, one job, or its mapped row snapshot |
| POST rollback | Token, row number, confirmation and live approval as applicable | Verified bounded restoration results |
| POST discard / forget | Token, plus confirmation for forget | Executable session revocation or removal of a job and snapshots |

## Boundaries to qualify

MySQL/MariaDB connection-level locks coordinate importer requests. Native saves and third-party hooks do not form a transaction. The field reader compares logical values, including ordered relationship IDs and normalized decimal representations. Replay/restore is conservative when an outcome is uncertain. External editors and custom hooks remain outside the importer lock.

The exact Pods 3.3.9.2 sources distinguish configured fields from the combined native/configured list and expose relationship ID output and selection options. These source checks inform the adapter; deployed behavior must still pass the disposable suite. [Pod API](https://github.com/pods-framework/pods/blob/3.3.9.2/classes/Pods.php) · [Field API](https://github.com/pods-framework/pods/blob/3.3.9.2/src/Pods/Whatsit/Field.php) · [Relationship options](https://github.com/pods-framework/pods/blob/3.3.9.2/classes/fields/pick.php) · [WordPress REST authentication](https://developer.wordpress.org/rest-api/using-the-rest-api/authentication/)
