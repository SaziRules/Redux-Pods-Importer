# Workspace regression tests

The two synthetic routes exercise the shipping UI with the same fixtures. They cover pretty and plain WordPress REST URLs, explicit destination selection, source preview, manual mapping, plan invalidation, field changes, publication consent, cursor handling and update recovery. The fixture does not boot WordPress or use a database.

## React DOM suite

Run from the plugin root. Keep test dependencies outside the distributed plugin.

```sh
test_deps=$(mktemp -d)
npm install --prefix "$test_deps" jsdom@31.0.1 react@19.3.1 react-dom@19.3.1
NODE_PATH="$test_deps/node_modules" node tests/ui/run.cjs
```

## Chromium suite

Provide a disposable WordPress core directory containing its bundled React and ReactDOM UMD assets under `wp-includes/js/dist/vendor`. The test loads those files and the plugin's JavaScript and CSS into a browser page. It checks the same interactions at desktop and phone sizes and asserts the page fits the viewport. Network requests to WordPress are mocked.

```sh
npm install --prefix "$test_deps" @playwright/test
"$test_deps/node_modules/.bin/playwright" install chromium
NODE_PATH="$test_deps/node_modules" RPI_WP_ROOT=/path/to/disposable/wordpress node tests/ui/run.cjs --browser
```

Set `RPI_BROWSER_CHANNEL=chrome` to use an installed Google Chrome. A passing DOM suite alone leaves browser layout, keyboard and live WordPress acceptance open.
