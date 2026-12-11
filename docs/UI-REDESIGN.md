# Administration redesign

## Findings

The installed 0.1 alpha uses one WordPress menu page, a second application sidebar, a dark control surface and four steps. Its first Pods response preselects a destination. Upload and configuration share a screen. Mapping omits source samples beside each select and hides actual Pods group names. The 0.2 candidate added diffs and history, but still made users navigate in a second shell and generated a stored plan when reviewing data.

## Design decisions

- Use the WordPress menu for stable, directly addressable screens. The dashboard's module links open working tools. The page title identifies the active section.
- Present Easy/Advanced as a saved user preference. Keep consent and error handling equally explicit in both modes. Make technical defaults available in grouped settings.
- Separate source upload, destination choice, mapping, read-only review, confirmed execution and results. Place a source example beside the destination select. Use compact group headings, text status labels and filters to review a long schema.
- Use the full-colour Redux emblem in the header and the supplied white menu icon. WordPress system typography, neutral surfaces, blue actions and amber warnings carry through every section.
- Report counts from discovered schemas and the signed-in user's journal. An unavailable count has an explicit loading or error state. Export and Presets have no working backend and stay out of navigation.

Rank Math’s published dashboard shows module cards under a native menu. Its setup wizard separates decisions by step, its mode control progressively reveals technical settings, and its General Settings screen groups related controls beside a section list. The installed 1.0.284 dashboard, wizard views and horizontal navigation were inspected on disk. The Redux UI uses its own markup, styles and assets. [Modules](https://rankmath.com/kb/managing-modules/) · [Setup wizard](https://rankmath.com/kb/how-to-setup/) · [Easy and Advanced](https://rankmath.com/kb/switch-from-easy-to-advanced-mode/) · [General Settings](https://rankmath.com/kb/general-settings/) · [Import and export](https://rankmath.com/kb/import-export-settings/)

## Browser evidence

The macOS WebKit runner exercised all six screens at 1280px and 375px with the WordPress runtime from Redux Labs. It captured 28 images of the plugin content area. The fixture includes 133 custom fields on one Pod, two data rows and an interrupted batch. The captures show the real plugin controls with generated REST responses. They do not include the surrounding signed-in admin sidebar. The separate installed-core test verifies the native submenu registration and its white icon. The authenticated LocalWP runner captures both together when site access is available. [Test commands](../tests/ui/README.md)
