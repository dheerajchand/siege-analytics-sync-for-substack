# Upgrade rehearsal handoff — 2026-12-15

**Status:** local upgrade rehearsal passed for the repository revisions. Continuity on the installed site remains unverified. No production changes were made.

- WordPress `GET /wp/v2/plugins?search=substack` returned `substack-sync-enhanced/substack-sync`, **Substack Sync Enhanced**, `active`, `1.3.0`. This identifies the installation, not its file contents.
- Before the docs PR, GitHub `main` and `develop` were verified at `b2e9378724df5558e3b1ba2002e6005142e893b8` (plugin header and stable tag: `1.4.0`). Their `substack-sync.php` blob is `60db1eb554d8b8d8cb357e3802974045c150f0ea`. That equality is between repository refs, not between the live and candidate plugins.
- Independent Claude verification did not inspect 1.3.0 source. Separately, local Git history at `35f28ce` has the 1.3.0 header and main-file blob `c3e49fa4fdd4638c1748023552d9a4661145c9ab`. `git diff 35f28ce b2e9378 -- includes uninstall.php` is empty; both repository revisions reference the same prefixed `substack_sync_log` table. No live file hashes were collected. A fatal error on simultaneous activation is plausible, not observed or required to pass.

## Local staging result

Docker Desktop 29.9.3 was available for the rehearsal. An internal-only Docker network hosted WordPress 6.9.4 and a disposable MariaDB database. The fixed local RSS feed contained one item and one image. The baseline used repository revision `35f28ce`, not a copy of the installed plugin. After importing the item, we deactivated 1.3.0 before activating 1.4.0 (`b2e9378`).

| Phase | Sync result | GUID → post ID / status | Total posts | Attachments |
| --- | --- | --- | ---: | --- |
| 1.3.0 baseline | 1 imported | `rehearsal-item-1` → 5 / publish | 2 | 1 (ID 6) |
| 1.4.0 first sync | 1 updated, 0 imported | `rehearsal-item-1` → 5 / publish | 2 | 1 (ID 6) |
| 1.4.0 second sync | 1 updated, 0 imported | `rehearsal-item-1` → 5 / publish | 2 | 1 (ID 6) |

Each sync processed one item with no reported errors. The staging containers were stopped. [PR evidence](https://github.com/dheerajchand/siege-analytics-sync-for-substack/pull/1#issuecomment-7757458265). This verifies repeat-sync behavior for the fixture, not production data, installed-file identity, or simultaneous activation. No production rollout is implied.

## Activation regression — local source acceptance, 2026-12-18

On MySQL 26.10.0, reactivating against a populated 1.3.0 log table made `dbDelta()` issue `ALTER COLUMN error_message SET DEFAULT ''` on `TEXT`. The upstream candidate `2db1f6c` failed the regression. The fix on this branch removes the quoted default only; the log writer already supplies the message on every write.

Replay with a disposable local engine: `bash tests/activation-schema.sh /path/to/wordpress-core /path/to/database-basedir`. Append `legacy-upgrade` to replay only the populated upgrade in WordPress session mode. The runner creates a private socket-only instance; it does not take site credentials or load `wp-config.php`. On WP 6.9.4 / PHP 8.5.12 the patched activator passed fresh installation, populated 1.3.0 upgrade and repeated activation on MySQL 8.0.46, 8.4.13, 26.10.0 and MariaDB 10.6.28, 10.11.20. Each ran under the WP session mode and `STRICT_TRANS_TABLES`. The MySQL 26.10.0 patched sync/restore drill also passed without activation diagnostics. These results apply to this source change, not to the unmodified candidate or the production site. Review and pin the integrated artifact before a site-copy rehearsal.
