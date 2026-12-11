# Release acceptance · 0.2.0-alpha.1

**Development artifact available. Production sign-off is pending.** Native WordPress integration, release-browser checks and the authorized staging import are pending. The archive installs through the standard WordPress ZIP layout. Installation and activation on the pinned stack still need an executed result.

| Acceptance item | Evidence and remaining work |
| --- | --- |
| Distribution | Reproducible 18-file ZIP, verified against source, with local assets and the original emblem. SHA-256 `5edacf1885e3b51948820a8ea6f09d4440911452703bf5d11cec588dcca45784`. |
| Multiple schemas and mapping | Offline synthetic case passed all 133 mappings and 96 records. Execute the group/field assertions against installed Pods. |
| Updates and data fidelity | Standalone tests cover scoped identity, unchanged values, blank behavior, protected data, stale values and duplicate protection. Verify all six original IDs, 160 relationship IDs, post bodies, Elementor metadata, thumbnails and real native values in WordPress. |
| Authorization and recovery | Standalone permission and state-machine checks passed. Execute real HTTP ownership/nonce checks and cross-process failure/restore exercises. New or partially written drafts require manual recovery. |
| Browser and accessibility | Both simulated REST modes passed in React DOM. Run the admin workflow at 1280px and 375px, keyboard acceptance and a manual screen-reader check. |
| Staging | Requires a backed-up, explicitly authorized staging clone and a one-record update verified before progressing to the full sequence. No production endpoint or live credential was used. |

The review can proceed on implementation, test coverage and packaging. Promotion depends on passing the recorded gates. [Test results](TEST-RESULTS.md) · [Prioritized backlog](ROADMAP.md) · [Staging acceptance sequence](ACCEPTANCE.md)
