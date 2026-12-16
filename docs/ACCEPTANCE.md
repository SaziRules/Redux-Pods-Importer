# Acceptance & rollout

The [current release acceptance report](RELEASE-ACCEPTANCE.md) records the alpha.9 MariaDB, Chromium and private backup results. The checklist below originated with the early offline build.

## Original offline checks
PHP lint, Node syntax check, isolated CSV/parser/mapping/boolean/number smoke tests. Actual supplied CSV and Pods export files checked for 133 custom-field mappings and 96 rows. These are not WordPress integration tests.

## Integration acceptance criteria
- Activate/deactivate safely with Pods active and inactive; admin screen and assets isolated; authorized/non-admin/anonymous/invalid nonce routes tested, owner isolation tested.
- Test fresh disposable meta-backed post types with text, paragraph, WYSIWYG, number, website, single and multiple relationships; correct target IDs, wrong type rejected, missing and ambiguous target blocked; drafts allowed as configured.
- Test exact and normalized mapping, manual overrides, unknown/unmapped/unsupported fields, blank preservation and explicit clearing, UTF-8/multiline HTML, quotes, apostrophes, safe HTML and field length constraints. Validate required and conditional fields, custom save hooks, permission restrictions and relationship selection limits.
- Ensure dry run does not modify posts, postmeta or Pods relationships. Check status, slug and ID unchanged on updates; new posts drafts; no changes to unrelated metadata, Elementor data, featured images, live Pages or standard Posts. Verify all values after save. Test partial failure, stale jobs, changed records, schema changes, retry, lock recovery and rollback/restore.
- Verify Yoast values in native UI, reindex as required and inspect final metadata. Canonical URLs require manual mapping. Robots directives are outside the supported destinations.
- Browser-test upload, mapping/search/filter, Easy/Advanced defaults, validation and progress; keyboard navigation, mobile and readable errors. Verify session cleanup, privacy, CSV formula safety and network interruptions.

## Miracle Plumbing staging sequence
Current known setup: Pods 3.3.9.2; `mp_service` 47 fields, `mp_service_area` 41, `mp_area_service` 45; six published service records already exist. Do not recreate them or unpublish them. First use one-row water heater test CSV; select `mp_service`, Update existing only, preserve blank values. Expect one update and zero creates; verify post ID and slug against staging. Explicitly approve staging published update only after backup. Verify `h1`, `hero_intro`, `intro_heading`, `intro_body` plus existing card_blurb/url_path. Test Elementor Dynamic Tags after import. Then services (six updates), service areas (10 intended records), area services (80 intended records). Import parents before children; expect 160 relationship values. Actual counts depend on existing content and are verified at preflight. For all files, review editorial review_flags before any live publishing. Leave final canonical URL and root-level rewrite migration for separate tasks. Verify no standard Post created by mistake. Check published destination links only when they exist. Retain client data outside product repository.

## Current execution record

The paragraphs above describe the original handoff and staging sequence. The candidate matrix, synthetic runner and outstanding release gates are recorded in [current test results](TEST-RESULTS.md) and [release acceptance](RELEASE-ACCEPTANCE.md). Canonicals now require an explicit mapping, a validated absolute URL and review of the preflight difference. Staging verification still includes rendered SEO and route behavior.
