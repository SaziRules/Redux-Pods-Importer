# Disposable WordPress integration suite

Run `./tests/integration/run.sh` from a checkout with Docker Compose v2, Python 3 and curl. The runner uses a unique Compose project, a fresh MariaDB database and synthetic records. No client configuration, tokens or CSVs are inputs. Apache and MariaDB communicate over an internal Docker network. The browser-facing port is unpublished. The runner removes its own containers, volumes and downloaded archives on exit.

The target matrix is WordPress 6.8.3, PHP 8.2, MariaDB 10.11.11, Pods 3.3.9.2 and Yoast SEO 25.8. WordPress and MariaDB come from official container images. The host fetches the two official plugin ZIPs before starting the isolated containers. For offline runs, pre-load the images and set `RPI_VENDOR_ZIPS` to a directory containing `pods.3.3.9.2.zip` and `wordpress-seo.25.8.zip`. The installer validates the plugin header versions before activation.

Set `RPI_PLUGIN_ZIP` to the intended release file to exercise that exact artifact. By default the runner builds a ZIP from the current working tree's runtime files. WordPress unpacks that ZIP, activates it without Pods, deactivates it and reactivates it with Pods and Yoast. It persists the fixture schemas via the Pods API, then starts the REST test in a fresh PHP process. Requests reach Apache over loopback and pass through PHP's multipart upload handling, WordPress cookie authentication, nonce verification and the plugin routes.

The acceptance test seeds six published course records, creates ten campus drafts and then eighty offering drafts. It compares content table snapshots around preflight, checks ownership and published-update approval, and starts a fresh PHP process to read 4,292 mapped custom values back through Pods. Each offering must resolve to the expected course and campus. It checks preservation of post IDs, slugs, statuses, content, featured images, unrelated metadata and a synthetic Elementor metadata value. A fourth, small schema exercises post-type-scoped ID and configured unique-field matching, required fields and role-restricted fields. The bulk schemas must expose all 28 expected group labels in their respective REST responses. Separate one-row checks cover a missing parent, repeated execute cursor, explicit live rollback consent and restoration of a previously populated title. It also reads the Yoast description from WordPress metadata. Verification of rendered Elementor layouts and Yoast indexables belongs to staging acceptance.

The fast command `php tests/integration/check-fixture.php` exercises the actual importer CSV parser and mapping helpers. Its expected totals are 28 groups, 133 custom-field mappings, 96 records and 160 parent references. It can run independently of WordPress and exercises no database persistence.

The baseline development host ran the fast command and PHP syntax checks. The full suite stopped before container provisioning because Docker Compose was unavailable. No WordPress, Pods or Yoast compatibility claim follows from the fast command. [Pods 3.3.9.2 release](https://github.com/pods-framework/pods/releases/tag/3.3.9.2)

Set `RPI_BROWSER=1` to add a real Chromium test after native read-back. The runner installs Playwright Core 1.55.0 in its scratch directory and uses the corresponding official browser image inside the disposable WordPress container’s network namespace. It generates login cookies for the synthetic lab administrator, uploads a one-row CSV through the shipping admin page, checks the diff, confirms with the keyboard, executes and downloads the report at desktop and mobile widths. This option also requires npm and the browser image. The GitHub acceptance workflow selects this mode for PRs and manual runs.


## Read-only LocalWP baseline

From the site's Local Site Shell, set `site_root` to the absolute WordPress public directory, `plugin_root` to the checkout and select a local administrator. Pass any number of authorized meta-backed Pod machine names. Explicit paths work when the plugins directory contains a symlink.

```sh
wp --path="$site_root" --user="$admin_id" eval-file "$plugin_root/tests/integration/local-site-inspect.php" "$pod_name"
```

The CLI probe checks its local host, opens a read-only database transaction and reports only aggregate counts. It compares discovered definitions, walks editable records, reads values through Pods, checks relationship targets and previews post-ID updates. It does not stage or execute an import. Read-only evidence cannot establish save hooks, rollback or preservation after a write. The disposable integration runner above owns those checks.

From the plugin checkout in a Local Site Shell, `sh tests/integration/local-check.sh "$pod_name"` locates the linked WordPress root and runs the one-record check. For installations outside the Local Sites directory set `RPI_WP_ROOT`. To select the administrator explicitly, use `local-roundtrip.php` as the eval-file with one Pod name. It seeds a synthetic draft with a non-unique text field, reviews and writes the field, checks native read-back, retries the cursor, restores the original value and verifies the seeded protected metadata. It uses a transaction on the same connection, requires InnoDB, rejects an external object cache, and checks that its generated fixture is absent after rolling back. As with any rolled-back INSERT, MySQL may consume an auto-increment value. The check never targets an existing client post.
