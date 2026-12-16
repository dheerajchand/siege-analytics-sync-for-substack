# Upgrade rehearsal handoff — 2026-12-15

**Status:** source comparison complete; continuity on the installed site is unverified. No live changes or staging syncs were performed.

- WordPress `GET /wp/v2/plugins?search=substack` returned `substack-sync-enhanced/substack-sync`, **Substack Sync Enhanced**, `active`, `1.3.0`. This identifies the installation, not its file contents.
- GitHub `main` and `develop` were verified at `b2e9378724df5558e3b1ba2002e6005142e893b8` (plugin header and stable tag: `1.4.0`). Their `substack-sync.php` blob is `60db1eb554d8b8d8cb357e3802974045c150f0ea`. That equality is between repository refs, not between the live and candidate plugins.
- Independent Claude verification did not inspect 1.3.0 source. Separately, local Git history at `35f28ce` has the 1.3.0 header and main-file blob `c3e49fa4fdd4638c1748023552d9a4661145c9ab`. `git diff 35f28ce b2e9378 -- includes uninstall.php` is empty; both repository revisions reference the same prefixed `substack_sync_log` table. No live file hashes or staging database results establish shared-state continuity. A fatal error on simultaneous activation is plausible, not observed or required to pass.
- Runtime preflight: Docker CLI `/usr/local/bin/docker`, context `desktop-linux`; the endpoint `unix:///Users/dheerajchand/.docker/run/docker.sock` was missing. `/Applications/Docker.app` is installed; `wp` was not on PATH. PHP alone does not provide a staging WordPress database or feed fixture.

**Next:** start Docker Desktop, verify `docker info` returns a server version, then provision an isolated staging copy with the installed 1.3.0 plugin, representative import history and a fixed feed. Follow the README upgrade rehearsal and record baseline, run-one and run-two GUID mappings and counts. Do not substitute production for staging.
