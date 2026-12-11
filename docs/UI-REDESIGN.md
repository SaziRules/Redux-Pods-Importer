# Administration redesign

## Redux gradient workspace · 0.3.0-alpha.4

The supplied ref.png drove the white product rail, full-width primary action, centered mode control, separate sample download and underlined source heading. Redux’s band runs from indigo through brand blue into red. The illustrated upload and dashboard headings give way to a smaller band during mapping, validation and execution. All six sections share spacing, type, active navigation, focus indicators and card surfaces.

The product rail begins at the WordPress content boundary. Desktop keeps the native sidebar and its collapsed state. At 1100 px and below the product links yield to WordPress navigation, freeing width for destination fields and CSV samples. Phone users reach the full section list from the native WordPress drawer.

These WebKit views use WordPress runtime assets and a synthetic menu and data set. The ZIP contains the original Redux emblems and a bundled 50 KiB spreadsheet illustration. [Desktop upload](screenshots/upload-desktop.jpg) · [Mobile upload](screenshots/upload-mobile.jpg) · [Visual mapping](screenshots/mapping-desktop.jpg)

## Import / Update workspace · 0.3.0-alpha.3

The supplied Desktop reference shows WP Ultimate CSV Importer’s left navigation rail, Import / Update action, centered mode control, sample download and local upload panel. The installed version 9.3.4 also includes screenshots of the destination chooser, visual and dropdown mappers, and import results. Its two mapping methods and its create/update choice are documented by the publisher. [Official import walkthrough](https://www.smackcoders.com/documentation/wp-ultimate-csv-importer-pro/how-to-import-csv) · [WordPress.org screenshots](https://wordpress.org/plugins/wp-ultimate-csv-importer/#screenshots)

Redux uses those interaction patterns with the existing Pods schema and import engine. The upload page offers a local device source, a working sample download and file requirements. Configuration uses the actual destinations returned for the signed-in user. The visual mapper places destination groups beside CSV headers and sample values. Every mapping can also be assigned by selecting a source and activating a destination, or by switching to the compact table. Progress, row activity and filtered results reflect the execution journal.

The desktop rail includes the full-color Redux emblem and a return to WordPress. The white menu icon and all previous page URLs are retained. On narrow screens a keyboard-operable workspace menu exposes the same destinations.

## Historical findings

The original 0.1 alpha used one WordPress menu page, a second application sidebar, a dark control surface and four steps. Its first Pods response preselects a destination. Upload and configuration share a screen. Mapping omits source samples beside each select and hides actual Pods group names. The 0.2 candidate added diffs and history, but still made users navigate in a second shell and generated a stored plan when reviewing data.

## Prior design decisions · 0.3.0-alpha.1

- Use the WordPress menu for stable, directly addressable screens. The dashboard's module links open working tools. The page title identifies the active section.
- Present Easy/Advanced as a saved user preference. Keep consent and error handling equally explicit in both modes. Make technical defaults available in grouped settings.
- Separate source upload, destination choice, mapping, read-only review, confirmed execution and results. Place a source example beside the destination select. Use compact group headings, text status labels and filters to review a long schema.
- Use the full-colour Redux emblem in the header and the supplied white menu icon. Locally bundled Geist, warm neutral surfaces, ink actions, cobalt focus and amber warnings carry through the screens.
- Report counts from discovered schemas and the signed-in user's journal. An unavailable count has an explicit loading or error state. Export and Presets have no working backend and stay out of navigation.

Rank Math’s published dashboard shows module cards under a native menu. Its setup wizard separates decisions by step, its mode control progressively reveals technical settings, and its General Settings screen groups related controls beside a section list. The installed 1.0.284 dashboard, wizard views and horizontal navigation were inspected on disk. The Redux UI uses its own markup, styles and assets. [Modules](https://rankmath.com/kb/managing-modules/) · [Setup wizard](https://rankmath.com/kb/how-to-setup/) · [Easy and Advanced](https://rankmath.com/kb/switch-from-easy-to-advanced-mode/) · [General Settings](https://rankmath.com/kb/general-settings/) · [Import and export](https://rankmath.com/kb/import-export-settings/)

## Workspace revision · 0.3.0-alpha.2

The previous dashboard gave the import action, statistics and settings the same visual weight. The revised overview reserves one illustrated entry point for the primary task. Its folded-metal study uses the approved emblem’s cobalt and red edges. A short ledger beside it shows counts returned by REST. Recent jobs and secondary tools sit underneath. The narrow layout stacks the feature, metrics and history in reading order.

The workspace uses a local Geist variable font, a system serif for the dashboard title accent, and monospace for filenames, identifiers and field counts. The original Redux header and menu images retain their source bytes. The artwork ships as an 86 KB JPEG and does not contain site data.

The import screens use a numbered step rail. After upload, the source and destination identify the work in progress. The mapping table shows group totals, mapping coverage and sticky field names while it scrolls. Status descriptions remain legible without color. In Pods Explorer, the selected destination’s name and storage sit beside its searchable field definitions.

## Browser evidence · 0.3.0-alpha.2

The macOS WebKit runner exercised all six screens at 1280px, 820px and 375px with the WordPress runtime from Redux Labs. It captured 42 images of the plugin content area. The fixture includes 133 custom fields on one Pod, two data rows and an interrupted batch. The captures show the real plugin controls with generated REST responses. They do not include the surrounding signed-in admin sidebar. The separate installed-core test verifies the native submenu registration and its white icon. The authenticated LocalWP runner captures both together when site access is available. [Test commands](../tests/ui/README.md)
