# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

861-Adventskalender: a mobile PWA for exactly two people who fill advent calendar doors for each other (Dec 1–24), mostly opened together, at the same table or in a video call. Concept (German): `doc/konzept.md`; user-facing docs: `README.md`. UI text, comments and commit messages are German.

## Commands

- `composer install`, then `php -S 127.0.0.1:8080 -t public public/router.php`. `.env` (see `.env.example`) with `APP_ENV=dev` enables a name-only login (`POST /auth/dev`); `FAKE_NOW=2026-12-01 07:00` or the in-app „Zeitreise“ (`POST /api/dev/time`, dev only) shifts the clock; it keeps running from that point (anchor in `<DATA_DIR>/fake-now.json`).
- `vendor/bin/phpunit` runs all tests, `--filter <name>` a single one. Tests use in-memory SQLite and `Clock::set()` (`tests/TestCase.php` has helpers `couple()`, `door()`, `act()`, `view()`, `startTogether()`).
- `php tools/console.php migrate|cron|backup|login-link <email>|users`.
- JS has no build step; check syntax with `node --experimental-default-type=module --check public/js/**/*.js`.
- **Deployment:** push to `main` runs `.github/workflows/deploy.yml` (shared platform workflow: `php -l`, composer, PHPUnit, then SSH deploy). A push to `main` is a production release.

## Runtime

FrankenPHP in Docker, code read-only under `/app`, writes only to `Config::dataDir()` (`DATA_DIR`, also `APP_DATA_DIR`) and `/tmp`. `public/index.php` serves `/health` and `/cron` (token `CRON_TOKEN`), otherwise `Advent\Http\App`. After each response it flushes the push queue and runs `Cron::run()` at most once a minute (no external cron required, but a webcron makes the 6:30 push punctual). Google credentials: `GOOGLE_CLIENT_ID` + `GOOGLE_CLIENT_KEY` (or `GOOGLE_CLIENT_SECRET`). `APP_URL` is optional (derived from the request). `APP_SECRET` and VAPID keys are optional (generated into `<DATA_DIR>/app.key` resp. the `kv` table).

## Architecture

- **Schema** lives in `Db::MIGRATIONS` (numbered, tracked by `PRAGMA user_version`, applied on connect). Only append; never edit an existing entry.
- **Time**: everything in Europe/Berlin via `Schedule` (door opens at `calendars.open_time` on day X; eve cutoff 22:00 the day before; async deadline per door). Always use `Clock`, never `time()`.
- **Prefill** (`Prefill::run`, at creation and via `POST /calendars/{id}/prefill` for the caller's own empty doors): fills a random share of each author's doors from `Prefill::recipes()` (content-free duels, type samples, built-in riddles/tasks), marked `auto = 1`; day 1 is always `reaction`.
- **Reminders** (`Cron::notifications`): morning push at each member's `notify_time`; fill reminders as one daily 18:00 summary (`Cron::fillReminders`).
- **Bonus duels** (`Bonus::sync`, also run by the cron): extra `kind = 'regular'` doors with `bonus = 1`, `author_role` NULL, on days from a fixed seeded order (`calendars.bonus_count`). Hidden until open, scored, excluded from letters. Only not-yet-open doors are added/removed.
- **Online push** (`Online::touch`, called for every authenticated API request): updates `users.last_seen` (max once a minute); coming back after 15 min notifies the partner, Dec 1–24 only, throttled per 3 h window via `Db::once`, quiet 22:30–06:00, per-member opt-out `members.notify_online`.
- **Doors** store `author_role` (`owner`/`partner`), not user ids, so doors exist before the partner joins. `kind` is `regular`, `appreciation`, `finale` or `practice` (day 0, no points).
- **Visibility**: `Doors::contentVisible()` – author always, others only once open. `secret` fields of a type go to `solution_json` and must never reach a non-author before the door is done. Every type's `view()` decides what each user sees; keep it that way when adding types.
- **Types** (`src/Types/`): `DoorType` subclasses with `meta()`, `fields()` (form schema rendered generically by `public/js/views/editor.js`), `view(Ctx)`, `act(Ctx, action, body)`, `players(Ctx)`. Register in `Registry::TYPES`; the client game module goes into `GAMES` in `public/js/views/door.js`.
- **Live room** (`Doors::tick/startRoom`): presence via polling (`GET /api/doors/{id}?poll=1`, 750 ms); when both members are present the server sets one start time 3.5 s ahead for all players. Clients sync clocks from `serverMs` and measure locally. `solo` starts only the caller, `restart` wipes plays and bumps `rooms.data_json.round` (new delays/tasks).
- **Scoring** only through `Ctx::finish()`: applies "live doors score only on their own day" (`doors.first_start`), the catch-up bonus for duels, writes `scores`, marks the door done. Totals and letters are always derived (`Calendars::totals/letters`).
- **Files**: `Files::store()` re-encodes with GD; access via `Files::canView()` based on `files.scope` (`door:ID`, `proof:ID`, `appr:CAL`). Attach uploaded ids with `Files::attach()` when saving content.
- **Asset versioning** (`src/Assets.php`): Cloudflare caches static files for hours, so `app.html` loads JS/CSS from `/v/<version>/…` (version = hash of mtimes/sizes), served by `public/index.php` with immutable caching; ES-module relative imports inherit the prefix, icons resolve via `import.meta.url`. The service worker lives in `assets/sw.js` and is served by PHP as `/sw.js` with `no-store`. Never reference `/js/…` or `/css/…` absolutely.
- **Frontend**: vanilla ES modules, `h()` DOM helper in `ui.js` (note: `replaceChildren`/`append` are patched to skip null). Hash routes in `app.js`. Game modules export `create(ctx)` → `{ el, update(view), destroy? }` and must tolerate `update()` being called on every poll.
