# Changelog

All notable changes to this project are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/), and the project adheres to
[Semantic Versioning](https://semver.org/).

## [Unreleased]

### Changed
- The generated wire types (`src/Contract/*`) are regenerated from the node's
  current `/schema/v1`, which had gained fields since the last run. A dataset
  now offers `dataNotice` (the operator's data notice: its text, and
  optionally a short label such as "Research purposes only"), `colorScale`,
  `renderEncoding` and `playbackFps`; the discovery document offers `abuse_contact` and
  `federation`. All are optional upstream and additive. Nothing in the plugin
  reads them yet, so no output changes. The plugin doesn't read
  `WireDataset.updatedAt` or sync with `?since=`, the two readers a notice
  change affects upstream. The Datasets list in wp-admin shows the publish
  API's `updated_at`, which moves when an operator changes a dataset's notice,
  as the portal's own *Updated* column does.
- The wire types are regenerated again for Terraviz's Phase 4a volume contract:
  a dataset may now carry `volume`, a 3D field (its atlas video's link, codec,
  layout and colour scale) that rides on a data-encoded video dataset. It is
  optional and additive upstream, and the schema requires none of its members.
  The plugin reads none of it: a card and an embed for a dataset with a volume
  are exactly what the same dataset renders without one, and the atlas link
  never reaches the page (`RendererTest` pins both). The globe inside the
  iframe is what draws the volume. A volume's layout adds at most 16 KB of
  JSON to that dataset's row in the cached catalog, which is compressed.

### Fixed
- The "Globe loading" setting's **"Load as soon as the page loads"** (eager)
  option now actually loads the globe on page load. Previously the telemetry
  posture was saved but never reached the renderer or frontend, so — with the
  click-to-load poster off — every embed still deferred to scroll-into-view
  regardless of the choice. The renderer now emits `data-terraviz-mode="eager"`
  and the frontend boots the iframe immediately for it. The click-to-load
  poster still takes precedence when enabled.
- The screenshot / visual-regression workflow starts WordPress again.
  `wp-env start` was failing to build the PHP 7.4 image because Debian 11
  (bullseye) reached end-of-life and its security packages left the regular
  mirrors. `@wordpress/env` moves from 10 to 11.17, which points those images at
  `archive.debian.org`. `.wp-env.json` now pins `"port": 8888`, because wp-env 11
  would otherwise fall back to a random port when 8888 is busy, and Playwright,
  the E2E setup and the README all expect 8888. The workflow now also runs on
  changes to `package.json`, `package-lock.json` and `.wp-env.json`. The
  publisher-dashboard baseline (and WordPress.org listing image 6) is refreshed
  for the restyled notices in WordPress 7.1, which the E2E site now runs.

### Added
- Fullscreen toggle on the interactive globe embeds. Once a globe loads, a
  button overlaid in its corner expands the embed to fullscreen (and back),
  wired for keyboard use and screen readers. Progressive enhancement only —
  the button is added client-side and hidden where the browser doesn't allow
  element fullscreen (e.g. iOS Safari), so the SSR fallback is unchanged.
- The **Settings → Terraviz** screen now explains a hidden **Publishing**
  section. A user who can open the screen (`manage_options`) but lacks the
  plugin's `manage_terraviz` capability previously saw the service-token
  (Client ID / Client Secret) fields silently missing; they now get a notice
  naming the capability and how an administrator can grant it — or, for an
  administrator missing it, to deactivate and reactivate the plugin. When the
  capability is explicitly denied on the user account (which outranks any role
  grant, so reactivation can't help), the notice says so and gives the
  `wp user remove-cap` command that lifts the denial instead.

### Security
- Cleared every open Dependabot advisory in both dependency trees. On the
  Composer side, `squizlabs/php_codesniffer` moves to 3.13.6 (CVE-2026-67434,
  command injection in the gitblame report) and `wp-coding-standards/wpcs` to
  3.4.1 (CVE-2026-45293, arbitrary code execution). On the npm side, the
  in-range advisories are picked up by a lockfile refresh, and the transitive
  packages `@wordpress/scripts` still pins to vulnerable versions are patched
  through `overrides` in `package.json`. All of these are build/test tooling —
  no runtime plugin code changed, and the shipped `build/` output is byte-for-byte
  identical.
- Patched the next round of npm Dependabot advisories (48 of 52 open alerts),
  including the two critical ones in `shell-quote` and `proxy-addr`, plus
  `axios`, `fast-uri`, `adm-zip`, `joi`, `ip-address`, `svgo`, `js-yaml`,
  `brace-expansion`, `browserslist`, `compression`, `http-cache-semantics`,
  `source-map-js`, `markdown-it`, `postcss-selector-parser`, and the
  `@opentelemetry/instrumentation-*` family. In-range packages get a targeted
  lockfile update; the rest are new or raised `overrides`. As before, it's all
  build/test tooling and the shipped `build/` output is byte-for-byte
  identical. Four alerts have no compatible upstream fix yet: `extract-zip` (no
  patched release), `sprintf-js` (no patched release), and `simple-git`
  (fixed only in v4, which `@wordpress/env` doesn't support yet).

## [0.4.0] - 2026-07-06

Phase 4 — post/blog bridge (one-way WP → Terraviz discovery).

### Added
- Opt a published WordPress post into "Show this post in Terraviz" from a
  block-editor document panel (publish-tier users). On save, the plugin syncs a
  Terraviz blog **stub** — a short markdown summary plus a canonical link back
  to the WP post — carrying the datasets/tours cited by the Terraviz blocks in
  the post. WordPress stays the source of truth; there is no two-way body sync.
- The sync owns idempotency (the blog API has none): it stores the Terraviz
  post id in WP post meta and updates in place on re-sync, recreating only if
  the stub was removed upstream. Remote calls are deferred to a near-immediate
  cron event so saving a post never blocks on the network. Turning the toggle
  off, unpublishing, or deleting the post takes the stub down.

## [0.3.0] - 2026-07-06

Phases 2–3 — WordPress account mapping and the authenticated publisher dashboard.

### Added
- **Publisher dashboard** (wp-admin, a React `@wordpress/element` app): list
  datasets by lifecycle state, create/edit drafts with inline field-validation
  errors, and publish/retract/delete — all proxied server-side. Actions are
  attributed to the shared `service` identity (upstream limitation), surfaced
  in the UI.
- Server-side **publish proxy**: `PublishClient` performs the full dataset write
  set (list/create/update/publish/retract/delete) against the Terraviz publish
  API, attaching the stored Cloudflare Access service token in PHP so it never
  reaches the browser. Same-origin REST proxy `terraviz/v1/publisher/datasets*`,
  gated by capability tiers (draft tier for create/edit drafts; publish tier for
  publish/retract/delete and for editing an already-published dataset) plus a
  credential-configured check, with an allowlisted dataset body; the node stays
  the authoritative validator.
- **Asset upload** through the presigned-R2 flow: the browser hashes the file
  (`sha256`), the plugin proxies `init` to mint a short-lived presigned `PUT`,
  the browser uploads the bytes **directly** to storage, and the plugin proxies
  `complete` (the node re-verifies the digest and sets the dataset's ref). The
  service token never touches the upload; video transcodes asynchronously
  (HTTP 202). REST `POST /publisher/datasets/:id/asset` and
  `.../asset/:upload_id/complete`. The direct byte upload is cross-origin, so the
  node's storage bucket must allow the WordPress site's origin (CORS).
- Custom `manage_terraviz` capability, granted to administrators on activation
  and cleaned up on deactivation/uninstall, so a site owner can delegate
  Terraviz configuration without full `manage_options`.
- WP-role → publish-intent mapping (`Support/Capabilities.php`): local
  authorization — WordPress, not Terraviz, gates who may act through the plugin.
- Encrypted **service-token** slot in settings: a Cloudflare Access
  `Cf-Access-Client-Id` + `Cf-Access-Client-Secret` pair. The client id is
  stored in the clear; the secret is encrypted at rest (libsodium `secretbox`,
  OpenSSL AES-256-GCM fallback) and never returned to the browser. Read-only
  "Verify credential" probe (`GET /api/v1/publish/me`).
- Distributable plugin packaging: `bin/build-zip.sh` produces an installable
  `terraviz` ZIP (bundling the compiled blocks, stripping dev files via
  `.distignore`), surfaced as a downloadable CI artifact on every run and as a
  versioned asset on tagged GitHub Releases (`.github/workflows/release.yml`).
  A `bin/check-version.sh` guard fails the build if the version disagrees across
  its sources. See `docs/RELEASING.md`.

### Fixed
- Plugin activation/deactivation no longer fatals when a caller (e.g. WP-CLI)
  invokes the `activate_terraviz` / `deactivate_terraviz` hook with `null`
  instead of a boolean — the lifecycle callbacks now accept a nullable flag.

## [0.1.0] - 2026-07-06

Phase 1 — the zero-credential embed plugin.

### Added
- Dataset, Tour, and Catalog Gutenberg blocks, each with a server-side
  rendered, accessible, indexable fallback and a lazily-loaded globe iframe.
- `[terraviz]` shortcode and automatic Terraviz URL embeds, sharing one PHP
  renderer with the blocks.
- Settings screen: node origin (default canonical), default embed options,
  loading/telemetry posture, and a public "test connection" probe. No
  credential field.
- Catalog and dataset caching in WordPress transients.
- PHP wire-contract value objects generated from Terraviz's published
  `/schema/v1` JSON Schema via `bin/generate-contracts.php`.
- Block-editor typeahead picker: search datasets/tours by title (backed by a
  same-origin, `edit_posts`-gated REST endpoint over the cached catalog), store
  the id automatically, with a "Copy shortcode" button for Classic authors.
- Right-Now Hero block: embeds the node's curated featured dataset
  (`/api/v1/featured-hero`), updated automatically.
- Related Datasets block: a "more like this" card rail from
  `/api/v1/datasets/:id/related`. Both also available as `[terraviz hero]` and
  `[terraviz related="…"]` shortcodes.
- PHPUnit unit tests and a CI smoke test that hits the canonical node's public
  API and asserts a block renders.

Depends on the Terraviz embed-URL grammar `v1` and wire schema `v1`.
