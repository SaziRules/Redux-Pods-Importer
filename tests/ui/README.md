# Admin UI regression checks

The fixture uses 133 configured custom fields on a single synthetic Pod. It loads the shipping JavaScript and CSS alongside a local WordPress installation’s React, React DOM, element and escape-html packages. The transport uses generated records and never contacts WordPress. Both plain and pretty REST URL modes run across the six admin sections. Browser runs additionally check the viewport and can capture the plugin content area shown to the tester.

The importer scenario checks a blocked relationship, manual correction, stale-plan rejection, published-record consent, a transport interruption after the first acknowledged batch, retry from the saved cursor, spreadsheet-safe report generation and recovery. The Explorer and mapping scenarios use a field in the final group. On mobile the suite checks that the mapping region scrolls horizontally while the page fits the viewport.

Set `RPI_WP_ROOT` to the absolute path to the WordPress public directory. For Redux Labs this is `$HOME/Local Sites/redux-labs/app/public`. Install test-only dependencies separately from the plugin.

```sh
export RPI_WP_ROOT="$HOME/Local Sites/redux-labs/app/public"
test_deps=$(mktemp -d)
npm install --prefix "$test_deps" jsdom @playwright/test
export NODE_PATH="$test_deps/node_modules"
node tests/ui/run.cjs
```

## Fixture screenshots and layout

Browser runs use 1280px, 820px and 375px viewports. The fixture embeds each stylesheet’s local images and fonts so dashboard artwork, Geist and WordPress icons can render with network access disabled. Captures show the plugin content area with generated REST responses.

Set `RPI_TEST_SECTION=import` or another screen key to repeat an individual screen.

```sh
"$test_deps/node_modules/.bin/playwright" install chromium
RPI_SCREENSHOTS="$PWD/dist/studio-screenshots" node tests/ui/run.cjs --browser
```

Set `RPI_BROWSER_CHANNEL=chrome` to use installed Google Chrome. On macOS with the command line developer tools installed, `node tests/ui/run.cjs --webkit` runs the same fixture in a native Apple WebKit web view. `RPI_SCREENSHOTS` is optional for either browser. Capture filenames start with `fixture-` and include their viewport width.

## Authenticated Redux Labs screenshots

```sh
RPI_BROWSER_CHANNEL=chrome RPI_SCREENSHOTS="$PWD/dist/local-preview" node tests/ui/local-preview.cjs
```

This opens a fresh browser for the operator to sign in to `redux-labs.local`. It checks the WordPress submenu and authenticated REST indicator, then captures all six live admin sections at desktop and mobile widths. It leaves import and configuration controls untouched and closes the session when finished. Screenshots can contain site information and belong outside the distributable plugin. Live upload-to-results browser tests on synthetic database records run through the separate disposable integration suite.
