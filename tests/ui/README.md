# Admin UI regression checks

The fixture uses ten synthetic Pods and 133 configured custom fields on the course Pod. It loads the shipping JavaScript and CSS alongside a local WordPress installation’s admin styles, React, React DOM, element and escape-html packages. Generated REST responses exercise both plain and pretty URLs across the six admin sections.

The importer scenario checks the sample CSV and delimiter, strategy and Pod radios, source search, drag-and-drop, keyboard mapping and exclusion across both mapping views. WebKit and Chromium send native Return keys to actual controls and dispatch drag events with a browser DataTransfer. JSDOM uses a memory-backed drag payload and button clicks. The tests also cover a blocked relationship, stale-plan rejection, published-record consent, per-row progress, transport interruption, cursor retry, filtered results, CSV report escaping and recovery.

Set `RPI_WP_ROOT` to the absolute path to the WordPress public directory. For Redux Labs this is `$HOME/Local Sites/redux-labs/app/public`. Install test-only dependencies separately from the plugin.

```sh
export RPI_WP_ROOT="$HOME/Local Sites/redux-labs/app/public"
test_deps=$(mktemp -d)
npm install --prefix "$test_deps" jsdom @playwright/test
export NODE_PATH="$test_deps/node_modules"
node tests/ui/run.cjs
```

## Fixture screenshots and layout

Browser runs use 1280px, 820px and 375px viewports. The fixture mounts the plugin in WordPress’s admin content wrapper and embeds local styles, images and fonts for offline rendering. Captures include a representative native WordPress menu with installed menu/toolbar styles, the plugin navigation, the current step and generated records. Layout checks exercise expanded, folded and mobile-open native navigation.

Set `RPI_TEST_SECTION=import` or another screen key to repeat an individual screen.

```sh
"$test_deps/node_modules/.bin/playwright" install chromium
RPI_SCREENSHOTS="$PWD/dist/native-admin-screenshots" node tests/ui/run.cjs --browser
```

Set `RPI_BROWSER_CHANNEL=chrome` to use installed Google Chrome. On macOS with the command line developer tools installed, `node tests/ui/run.cjs --webkit` runs the same fixture in a native Apple WebKit web view. `RPI_SCREENSHOTS` is optional for either browser. Capture filenames start with `fixture-` and include their viewport width.

## Authenticated Redux Labs screenshots

```sh
RPI_BROWSER_CHANNEL=chrome RPI_SCREENSHOTS="$PWD/dist/local-preview" node tests/ui/local-preview.cjs
```

This opens a fresh browser for the operator to sign in to `redux-labs.local`. It checks the WordPress submenu and authenticated REST indicator, then captures all six live admin sections at desktop and mobile widths. It leaves import and configuration controls untouched and closes the session when finished. Screenshots can contain site information and belong outside the distributable plugin. Live upload-to-results browser tests on synthetic database records run through the separate disposable integration suite.

## Authenticated LocalWP workflow check

From the Redux Labs Site Shell, make the test-only `@playwright/test` package available via NODE_PATH and run `node tests/ui/local-workflows.cjs`. Sign in inside the new local Chrome window. The browser uses the installed application, submits a synthetic TSV for an update-only review expected to skip, checks rejection of an invalid REST nonce and discards the temporary upload. It reads the installed Free importer screens and prints recognized workflow controls. Network requests are limited to the local site. No cookies, screenshots or source rows are exported.
