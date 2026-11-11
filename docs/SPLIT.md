# Split plan: opensongdatabase + openplanner

Historical proposal: the split has since happened, and several decisions below
changed. This document describes the original plan, not the current file map or
implementation. See the README and AGENTS.md for current Planner behavior.

## Target repos

**opensongdatabase** – songs, versions, ChordPro rendering, Play/view modes, exports, audio/storage, imports, suggestions, history, search, support form, and a public + token API.

**openplanner** – organizations, people/teams/positions, services and song plans, scheduling, blockouts, notifications/push. Talks to opensongdatabase over HTTP only; it stores `song_id` (plus a cached title/key) and never joins `songs`.

## File ownership

| opensongdatabase | openplanner |
| --- | --- |
| `index/songs/song.php`, `lib/page.php`, `api.php`, `audio.php`, `download.php`, `files.php`, `suggest*.php`, `song_lookup.php`, `import*.php`, `maintenance*.php`, `library.php` (history/aliases only), `robots.php`, `sitemap.php`, `support*.php`, `policies.php`, `tools.php`, `suggestions.php`, `regenerate_files.php` | `team.php`, `plan.php`, `org.php`, `services.php`, `notify_worker.php`, `push.php`, `lib/orgs.php`, `lib/scheduler.php`, `lib/notify.php`, `lib/webpush.php` |
| `lib/{songs,languages,song_*,chordpro,files,storage,media,cdn,import_*,worship_import,seo}.php`, `assets/{song-layout,library-tools,search-feedback,diff,langs}.js` | `assets/pwa.js`, `assets/datepick.js`, `sw.js` push handlers |
| tables: `songs`, `song_versions`, `song_files`, `import_*`, suggestions, revisions, aliases, support | tables: `organizations`, `org_*`, `people*`, `teams`, `positions`, `person_positions`, `services`, `service_songs`, `service_assignments`, `blockouts`, `notifications`, `push_subscriptions` |

Shared (copied into both, later a tiny shared package): `bootstrap.php`, `security.php`, `antispam.php`, `header.php`, theme/header assets, UI language catalog, `migrations.php`, `monitoring.php`.

## Coupling to cut

1. `services.php` joins `songs` and calls `loadVersions` → read from the planner's local `library_songs` snapshot.
2. `plan.php` embeds `song?embed=1&play=1&id=&key=` frames → planner serves its own embed page from `library_songs` using the shared renderer assets.
3. `library.php` `usage` queries `services` → move to openplanner (`GET /usage?song_id=`); OSD links or calls it with a token.
4. `users` / sessions are referenced by both → duplicate per app; no cross-app identity.
5. `sw.js` Play caching spans both; keep one per origin.

## API contract (opensongdatabase)

- Public read: `GET /api.php` (search/paginate), `GET /api.php?id=`, new `GET /api.php?ids=1,2,3` (max 100).
- Planner needs: id, titles per language, artist, original_key, merged chart, `lyric_line_groups`, audio URL.
- Service tokens (hashed, scoped `read`) in a new `api_tokens` table; planner keeps its token in config.
- Add `/api/v1/…` alias once stable; CORS allowlist for the planner origin.

## Decisions (confirmed)

- **Separate databases.** Neither app reads the other's tables; the planner never joins `songs`.
- **Separate accounts.** Each app has its own `users`, sessions, TOTP and roles. No SSO. Org membership lives only in openplanner; site roles (`admin/editor/user`) only in opensongdatabase.
- **Planner imports songs from opensongdatabase.** A planner editor/scheduler picks songs via the OSD search API and imports them into a local `library_songs` table (`source_song_id`, `source_url`, titles/artist/original_key, per-language ChordPro versions, `source_updated_at`, `imported_at`). `service_songs` references the local row, so plans keep working if OSD is down. Re-import/refresh updates the snapshot; a source that has gone away leaves the local copy intact and flagged.
- Import uses the existing public `GET api.php?id=` (already returns versions, `original_key`, audio) plus search; add `?ids=` for batches and an optional read-only `api_tokens` for rate limits. Planner stores only OSD base URL/token in config and uses the guarded fetch helper (SSRF checks, HTTPS, size/time limits).
- Play frames in the planner render from the local snapshot using the shared chart renderer/layout assets, so no cross-origin iframe is needed.

## Steps

1. While still monolithic, add `?ids=`, a planner-side `SongClient` and `library_songs` import/refresh UI; switch `services.php`/`plan.php` to the snapshot and drop the join. Ship and verify on staging.
2. Split migrations: OSD keeps 024–033 and its baseline; planner gets its own baseline (org tables, 034). Copy owned tables with `mysqldump`.
3. Create the `opensongdatabase` and `openplanner` repos with `git filter-repo` per path list to keep history.
4. Split `README`, `AGENTS.md`, `.github/workflows/checks.yml`, and tests (`authenticated.cjs`, `notifications.cjs` → planner; layout/rendering/lookup/diff → OSD).
5. Deploy separate staging hosts; set planner `OSD_BASE_URL` and token; rerun remote checks.
6. Redirect old planner URLs (`/team`, `/plan`) to the planner host.

The planner now defaults to `https://worshipdb.asia`; server deployments can override it via `OSD_BASE_URL` or `osd.base_url`.
