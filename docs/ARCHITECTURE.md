# Technical implementation

## Runtime boundary
WordPress plugin bootstrap registers a private admin screen. `wp.element` supplies React; CSS and JS are scoped and bundled. REST namespace `redux-importer/v1`, cookies + WP REST nonce, administrator capability on every route. Existing Pods definitions are read, not changed. `pods_api()->load_pod` and `pods()->fields()` are the discovery adapter; `pods($type,$id)->save()` is the custom field write adapter. WordPress post APIs create drafts and update mapped title/excerpt. No custom database table writes. Public API references: https://docs.pods.io/code/pods/fields/ and https://docs.pods.io/code/pods/save/ .

## REST contract
- GET `/pods`: supported meta-backed Pods post types. GET `/schema?pod=...`: field descriptor array (`key`, `label`, `type`, `group`, optional `target`, `multiple`, `supported`, `required`, `aliases`).
- POST `/upload`: multipart `file`, `delimiter`; returns source token, headers, count, first two rows. UTF-8 CSV only; hard size/row/column limits. No permanent media upload.
- POST `/preflight`: JSON `source`, `pod`, `mapping` (destination→source), `options` (`mode`, `preserve_blank`, `relationship_delimiter`). Server computes and stores plan, returns row-level status and counts. No content writes.
- POST `/execute`: `token`, `confirm:true`, `allow_live` boolean. Processes next row from server-owned plan, reports cumulative results; stops at first error. Server rechecks identity/status/modified time/schema and related records. Atomic site option serializes importer requests. One-hour transients scoped by current user. Not a transaction; partial rows possible. No auto resume after interruption.
- POST `/discard`: `token` deletes current user's session. Expired transients rely on WordPress cleanup.

## Production hardening backlog
Use explicit schema constraints and field permission evaluation, validate all related-object restrictions, read back each field, calculate value-level fingerprints, implement durable job IDs/idempotency and bounded batch/lock recovery, use audit snapshots with restore verification, avoid persisting unnecessary raw content, support safe cancellation/resume, verify slug collision across modes, verify Yoast indexing, add accessible progress and per-field previews. Integration tests must cover actual Pods return objects and API side effects. REST errors need proper typed status codes; plain permalinks and custom REST routing require testing. No production certification before these gates.
