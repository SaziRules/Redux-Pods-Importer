# Changelog

## 0.2.0-alpha.1 · 2026-12-11

Development candidate for disposable-site evaluation.

- Limit writes to permitted custom post types and explicitly supported destinations. Expose configured Pods groups, literal defaults, field restrictions and relationship limits/statuses.
- Parse strict UTF-8 CSV with a quoted BOM header, multiline fields and explicit size bounds. Explain matching suggestions, block ambiguities and expose same-named Pods/Yoast fields separately.
- Add post ID and eligible unique field identity alongside slug. Preview before/after values, detect concurrent mapped changes, re-resolve relationships, and check persisted values through the owning API.
- Add manually mapped Yoast canonical URLs. Retain draft-only creation, separate live-update approval, protected content boundaries and skip for unchanged records.
- Add persistent per-owner history, replay-safe execution cursors, per-row snapshots and bounded restoration. Preserve the known post ID on partial draft writes.
- Update the WordPress React workspace with source preview, field diffs, progress, themed responsive layouts and recovery controls. Ship the approved emblem and locally bundled interface fonts.
- Add synthetic regression tests, an isolated WordPress/Pods/Yoast acceptance runner, a live admin browser test and a deterministic plugin ZIP build.

## 0.1.0-alpha

Imported the original WordPress plugin, documentation and offline smoke tests from the supplied archive at commit `00aaa7e`.
