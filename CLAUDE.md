- **Values from AniList (card 7127):** every value goes through `App\Support\AniListValue` in the DTOs (cut to its column, or null), so
  a new field gets its column's length there. `persistBatch()` skips a title it can't store and logs it, but a lost connection or a
  lock still fails the job. A missing `isAdult` is null, not false. A full sweep follows when an incremental one stops at the page
  depth limit. The stale refresh calls a title gone after three nights, and looks at flagged-out titles again after 180 days.
- **Links between titles (card 7135):** relations and recommendations wait in Redis (`sync:pending_*`, then `sync:waiting_*` by first
  seen, 90 days) until both titles are here. `ResolvePendingLinks` takes one out only after it is stored. Tests use `FakeRedisLists`.
# AniTrack - Project Conventions

## Feature Flags

All new user-facing features MUST be gated behind a feature flag using Laravel Pennant. This allows testing features on production with specific users before enabling them for everyone.

### Adding a new feature flag

1. Define the flag in `app/Providers/AppServiceProvider.php` → `defineFeatureFlags()`:
   ```php
   Feature::define('my-feature', fn ($user) => false);
   ```

2. Use **kebab-case** for flag names (e.g., `playlists`, `social-profiles`, `anime-reviews`).

3. Check the flag in PHP (controllers, middleware, etc.):
   ```php
   use Laravel\Pennant\Feature;

   if (Feature::for($user)->active('my-feature')) {
       // feature-specific logic
   }
   ```

4. Check the flag in Vue components:
   ```vue
   <script setup>
   import { useFeature } from '@/composables/useFeature'
   const showFeature = useFeature('my-feature')
   </script>

   <template>
       <div v-if="showFeature">...</div>
   </template>
   ```

5. Manage flags at `/admin/features` — toggle between Everyone, Nobody, or specific users.

### When to use feature flags

- Any new page, section, or significant UI change
- New API endpoints that change user-facing behavior
- Do NOT flag internal refactors, bug fixes, or admin-only changes

## Tech Stack

- **Backend:** Laravel 13, PHP 8.4 (the lockfile needs 8.4; CI and production run 8.4)
- **Frontend:** Vue 3 + TypeScript, Inertia.js, Tailwind CSS (local controls in `resources/js/Components/ui`, no component library)
- **Database:** MySQL
- **Queue:** Redis + Laravel Horizon
- **External API:** AniList GraphQL API
- **SSR:** Inertia SSR with Node.js

## Key Patterns

- **Services** handle business logic (`app/Services/`)
- **API Resources** format data for frontend (`app/Http/Resources/`)
- **Form Requests** validate input (`app/Http/Requests/`)
- **Composables** for reusable Vue logic (`resources/js/composables/`)
- **Types** in `resources/js/types/` with barrel export from `index.ts`
- Anime uses **slug-based routing** (`getRouteKeyName()` → `'slug'`)
- API routes use `{model:id}` binding (not slug) for mutation endpoints
- Frontend mutations use **TanStack Vue Query** via composables

## Commands

```bash
composer install                # on Windows add --ignore-platform-req=ext-pcntl --ignore-platform-req=ext-posix
npm ci
vendor/bin/pint                 # fix style; CI runs `vendor/bin/pint --test`
npm run lint                    # ESLint (eslint.config.js); `npx eslint . --fix` fixes most of it
npm run build                   # vue-tsc + client build + SSR build
php artisan test                # Pest, in-memory SQLite (forced in phpunit.xml)
npm run test:e2e                # Playwright; needs `npm run build` first
```

On Shay's PC the default `php` is 8.3: put 8.4 first on `PATH`
(`export PATH="$(ls -d ~/.pvm/versions/php-8.4* | sort -V | tail -1):$PATH"`) and run Composer
as `php <that dir>/composer/composer.phar`.

## E2E

- `playwright.config.ts` starts `tests/e2e/serve.mjs`: it recreates a throwaway SQLite file
  (in the OS temp dir), runs `migrate:fresh --seeder=E2ESeeder` and `php artisan serve` on
  `127.0.0.1:8765`. Env overrides in the config beat `.env`: database cache (on the throwaway
  SQLite, so nothing cached by an earlier run survives), file session, sync queue,
  collection Scout driver, no Redis, no SSR, and Sentry, AdSense and the Google tag switched off.
- A second server on `127.0.0.1:8766` (own SQLite file) has the production Google tag IDs, for
  `google-tag.spec.ts` only (Playwright project `google-tag`). That spec lets the tag's scripts
  load and answers every other non-local request itself, so no hit reaches Google; it fails on
  CSP errors from the tag's page_view hits. On Shay's PC `www.googletagmanager.com` doesn't
  resolve (DNS blocks it; seen Nov 17, card 4533), so this spec fails locally with no
  `/g/collect` hits: rely on CI for it.
- A third server on `127.0.0.1:8767` (own SQLite file) has SSR on and talks to
  `node bootstrap/ssr/ssr.js` on port 13716 (`INERTIA_SSR_PORT`), for `ssr.spec.ts` and
  `size-limits.spec.ts` (Playwright project `ssr`). The first checks the raw HTML inside `#app` before any JS runs, then
  that the page hydrates without console errors.
- CI runs the suite in 3 parts on 3 machines (`E2E part n`, Playwright's `--shard`, card 8348). The required check `E2E`
  is green only when all of them are. Files go to the parts in order, by `PWTEST_SHARD_WEIGHTS` in `ci.yml`: change the weights when
  one part takes much longer. Every part has its own servers and database, so a spec can't count on what an earlier file did.
  To run one part here: `npx playwright test --shard=2/3`.
- Seed data lives in `database/seeders/E2ESeeder.php` (three anime + `e2e@example.com`).
- Specs fail on any browser console error. The production CSP is active in E2E (`APP_ENV=e2e`),
  so a CSP violation shows up as a failure: seed images must be `null` or on an allowed host.
- `throttle:auth` allows 5 auth requests a minute per IP, and 30 failed ones per email (card 7157), in production
  (`config/auth.php` `throttle_per_minute`). The E2E servers set `AUTH_THROTTLE_PER_MINUTE=60`:
  with the blog spec's admin login the suite went past 5 and smoke's signup got a 429
  (card 4479). Pest's `AuthenticationTest` checks the production limit.

## Deploy and release

- Laravel Forge deploys `main` on every push (GitHub webhook). Each merge is a production deploy:
  check https://anitrack.app afterwards (the `build/assets/app-*.js` hash changes).
- Releases are `vX.Y.Z` tags: `.github/workflows/release.yml` creates the GitHub Release with
  generated notes. The Chrome extension has its own: merging a higher `version` in
  `chrome-extension/public/manifest.json` and `package.json` makes the `extension-v*` release (card 7097), and every other
  change there replaces the `extension-dev-latest` prerelease.
- Production runs Inertia SSR: a Forge daemon runs `php artisan inertia:start-ssr`, and the
  deploy script runs `npm run build` and ends with `php artisan inertia:stop-ssr` (the daemon
  restarts on the new bundle). `bootstrap/ssr/` is built, not committed (gitignored).
- `GET /version` (card 4453) answers `{"version","commit","deployed_at"}` from the deployed
  checkout's `.git` (`App\Support\DeployedVersion`, plain file reads, no `git` process), so
  `curl -s https://anitrack.app/version` confirms a deploy went live. The route skips the `web`
  group (no session cookie, no CSP headers) and sends `Cache-Control: no-store`; without a
  `.git` it reports `unknown`. Other methods hit the `Route::any` fallback (404).
- After a deploy that changes a page's markup, check the live SSR HTML shows the change, not
  only `/version`. Nov 23 (card 5704, f03c8d2): PHP, the CSP and the client bundle were new,
  but the SSR server still rendered the old trailer iframe 10+ minutes later, so every anime
  page logged a CSP error and "Hydration completed but contains mismatches".
- Check SSR on the live site with `curl -s https://anitrack.app/ | grep -o '<div data-server-rendered="true" id="app">.\{0,80\}'`:
  the page's HTML should follow. Without SSR the page has only `<div id="app"></div>` (the props
  are in a `<script data-page="app" type="application/json">` before it, since Inertia 3).

## Quirks

- The Google Analytics ID lives in `config/analytics.php` (`GOOGLE_ANALYTICS_ID`); empty leaves the
  tag out. Google Ads is off (card 6403): its `ads_id` line there is commented out, and
  uncommenting it brings back the tag and its CSP hosts. `app.blade.php` queues the consent
  default and the config but only names the script in `<meta name="google-tag-src">`;
  `lib/googleTag.ts` downloads it after the app has mounted and the page has loaded (5 s at
  most). Don't put a `<script src>` back: on slow 3G it delayed the page by 1.5 to 3.5 s.
  E2E: `google-tag.spec.ts`. AdSense is `config/adsense.php`. The `google-adsense-account` meta
  tag is printed whenever a client is set (site verification), but `adsbygoogle.js` only when
  the page's resolved `features.ads` is true and `adsense.slot` is set (card 5715; ads are off
  since AdSense turned the site down for content quality). `AdBanner.vue` adds the loader
  itself if the flag turns on later in a visit (sign-in is an Inertia visit). E2E's servers
  have a made-up client and slot with the flag off; `adsense.spec.ts` checks no AdSense request.
- `env('X', fallback)` returns `''` for an empty `X=` line, so the fallback never applies.
- `/api/v1` (card 5528) is bearer-token only: `config/sanctum.php` has `'guard' => []`, so
  `auth:sanctum` never signs a request in by the session cookie. That's what makes the group's
  CSRF exemption safe (it lives in `routes/web.php`, so sessions still run). Don't put `web`
  back in that list; a web page that needs data uses its own session routes (`api/list`, ...).
  Pest: `PublicApiTest::test_a_signed_in_session_without_a_token_is_refused`.
  Tokens have abilities (card 7145): a route for list or playlists goes behind `token.can` (reading `list:read`, the rest `list:write`).
  Make tokens with `NewApiToken::make()` only: 12 months, abilities. Older ones have `*` and no end, and must keep working.
  Two weeks before its end a token is announced by email, once (`ApiTokenEnding`, daily `api-tokens:announce-ending`, card 9041).
- The catalogue in `/api/v1` (card 7045): browse, season, schedule, top lists, studios and people use the queries of the pages
  (`AnimeQueryService::query()`, `ScheduleService`, `Anime::topRated()` / `mostPopular()`, `Studio::withListableAnime()`,
  `Person::listableRoles()`), so change what may be listed there, not in a controller. Lists answer `data`, `total` and `meta`
  (`PagesResults`), sorted by id last so no title is on two pages; past the end is an empty page. Studios and people follow their
  pages' flags. Playlists (card 7057): changes to titles and deleting go to the site's own `PlaylistController`, so its answers
  are public API too: only add fields there. `DevelopersPageTest` fails when a route is missing from the Developers page. E2E: `public-api.spec.ts`.
- AniTrack for AI apps (card 7046, on for everyone since card 7090): the MCP server at `/mcp` (`App\Mcp`, laravel/mcp: `search_anime`, `read_list`,
  `save_to_list`, and on purpose nothing that deletes), signed in with OAuth (Passport). All routes are in `routes/mcp.php`, outside
  the web group; Passport's own are off. `User` keeps Sanctum's tokens: Passport's guard `mcp` has `McpUser` (the two traits clash)
  and `UseMcpAccount` swaps the real `User` in.
  `config/mcp.php` lists where an app may send people back to (Claude, ChatGPT, localhost): that list keeps a made-up "Claude" out,
  so don't widen it to `*`. `AskBeforeConnecting` forces the consent page every time. `ConnectedApps` lists and ends connections;
  whatever revokes API tokens must call it too. Access tokens last 1 h, an unused connection 60 days; `mcp:prune` cleans up,
  never `passport:purge` (it deletes rows Settings needs). Production needs `php artisan passport:keys` once.
  Requests without a working token count per address *before* auth (`throttle.failed`, card 7157; `/api/v1` too): Claude and ChatGPT share
  a few addresses, so don't lower those limits or the one of `/oauth/register` without thinking of them.
  Read-only connections (card 7145): the person picks it on the consent page (`NarrowAppAccess` swaps the scope `mcp:use` for
  `mcp:read`, never the other way), and `SaveToList` isn't there for them. A new tool that changes something needs the same `shouldRegister()`.
  Tests: `McpTest` (real HTTP flow), `mcp.spec.ts`.
- Security headers (card 5533): `SecurityHeaders` (web group) sends HSTS (`max-age=31536000`, no
  includeSubDomains/preload yet), nosniff, Referrer-Policy, Permissions-Policy and the CSP
  (`frame-ancestors 'none'`). No X-Frame-Options: Forge's nginx already adds SAMEORIGIN (and
  nosniff), and a second, different value made the header invalid. Routes outside the web
  group (`/version`, `/media/blog`, the feed) get only nginx's headers.
- Security hardening (card 5529): Horizon's gate is `is_admin` (not an email list). Profile
  stats follow the list's privacy: others see none for a private list, and private entries
  count only for the owner. `App\Http\Middleware\AuthenticateSession` (the framework's, skipped
  when the default guard isn't the session guard: `/api/v1` is in the web group and
  `auth:sanctum` makes Sanctum's RequestGuard the default, where the base class 500s on
  `viaRemember()`) signs other browsers out after a password change or reset; both also revoke
  every API token, in one transaction with the new password (card 7121), and so does closing an account. A new email address needs `current_password`; adding a passkey or an API token needs a
  password confirmed in the last 3 h (`POST /settings/confirm-password`, then the
  `password.recent` middleware answers 423 without it). Tokens unused for 180 days are refused
  (`App\Support\ApiTokenLifetime`, Sanctum's `authenticateAccessTokensUsing`) and deleted daily
  (`api-tokens:prune-unused`). A new token is only in the JSON answer that makes it, never in the session or a page prop, and
  Inertia's history is encrypted for signed-in pages (`HandleInertiaRequests`): whatever signs someone out calls
  `Inertia::clearHistory()` after `session()->invalidate()`, and code that reads `window.history.state.page` finds an
  `ArrayBuffer` (card 7140). On-demand AniList fetches (`/anime/al/{id}` for a title not in
  the DB) are capped at 10 a minute per IP and 30 for the site. MAL imports (card 7120) are refused over
  25 MB unzipped, 20,000 titles, any encoding but UTF-8 or any DOCTYPE (checked before text is read); one import asks AniList for
  1,000 titles at most, 10 uploads and 10 imports per person in 10 minutes, one preview kept. Import logs hold counts, never titles. `app.blade.php` sends a Consent Mode default
  (denied for `analytics.consent_denied_regions`, EEA/UK/CH) before `gtag('config')`; the
  Funding Choices CMP sends the visitor's choice as the update.
- Trailer facade (card 5704): the Trailer tab (the first tab when a title has one) shows
  `Components/TrailerFacade.vue`: the i.ytimg.com thumbnail and a play button. The player
  iframe (`youtube-nocookie.com/embed/<id>?autoplay=1`, or Dailymotion with no thumbnail) is
  only created when it's pressed: an up-front iframe cost ~1 MB of YouTube JS on every page
  view. URLs are parsed in `resources/js/lib/trailer.ts`. CSP: `img-src` has i.ytimg.com,
  `frame-src` youtube-nocookie and Dailymotion (www.youtube.com is no longer framed).
  E2E: `trailer.spec.ts` (answers YouTube's hosts itself and checks no player request before
  the click) and `ssr.spec.ts` on the seeded `trailer-e2e-show`.
- Trusted proxies (card 5703): the site is behind Cloudflare, so `config/trustedproxy.php`
  (MCPacks' file) lists Cloudflare's published ranges and `bootstrap/app.php` trusts only
  X-Forwarded-For and X-Forwarded-Proto from them. `$request->ip()` is then the visitor, so
  per-IP limits (`throttle:auth`, the AniList cap) are per visitor, not per edge; any other
  address keeps REMOTE_ADDR and its forwarded headers are ignored. The address itself is `CF-Connecting-IP`, which
  `VisitorAddressFromCloudflare` (runs before TrustProxies) puts in place of the forwarded list (card 8379). Every
  limiter key goes through `App\Support\ClientNetwork`: on IPv6 a visitor is the whole /64 network. Cloudflare changes its
  ranges rarely: recheck https://www.cloudflare.com/ips now and then. Pest: `TrustedProxyTest`.
- Error pages: `bootstrap/app.php` renders `ErrorPage` with `App\Support\ErrorPageProps`. With the
  `error-pages` flag on, 403/404/419/451 use the site layout (500/503 stay standalone). Errors
  thrown before `HandleInertiaRequests` ran (route model binding, CSRF) have no shared props,
  so `ErrorPageProps` shares them itself. Unknown URLs hit a `Route::any` fallback (no CSRF)
  so they get a session; keep it `any`, since a GET-only fallback turns other methods into 405.
  Laravel 13's CSRF middleware is `PreventRequestForgery`: excluding the deprecated
  `ValidateCsrfToken` subclass does nothing (a POST to an unknown URL answered 419, card 4488).
  PHPUnit skips CSRF, and a browser's same-origin POST passes it via `Sec-Fetch-Site`, so only
  `request`-fixture E2E (no such header, like curl) catches it (`error-pages.spec.ts`).
- Who is an admin (card 7162) changes only through `App\Services\AdminAccess`: `is_admin` can't be filled, the last admin stays, and in
  Admin it asks for the password and never touches your own account. The roles owner and content-manager are stored but open nothing yet.
- Packages (card 7124): `.npmrc` keeps npm from running their install scripts and from picking a version younger than 7 days; Composer 2.11 and
  Dependabot wait as long. An urgent fix: `npm install <package>@<version> --min-release-age=0`. A workflow job with a write right runs no package
  (`WorkflowsTest`).
- Audit trail (card 7113, `App\Services\AuditTrail`, table `audit_events`, 90 days, `php artisan audit:list`): every change through an
  `/admin` route is recorded by itself. Something new about a person's own account calls `account()`, which keeps nothing until the
  `security-events` flag is on for everyone; the privacy policy has to name it first. Ids only, never a name, an address, an IP or typed text.
  A bulk `tokens()->delete()` fires no model event, so it isn't in there.
- A new cached public list (card 8851): forget it in `AdminAnimeController::forgetPublicCaches()` (Discover's own in
  `DiscoverService::forgetLists()`). `AdminAnimeVisibilityTest` opens every public page and finds a list that keeps a hidden title.
- NSFW (card 4198): `anime.nsfw_at`, set by admins on the anime edit page (`admin.anime.nsfw`),
  never written by an AniList refresh (that writes `is_adult`). Public queries use
  `Anime::safeForWork()` (not adult, not NSFW) next to `visible()` (not hidden); raw joins on
  `anime` (PeopleController) and in-memory filters (DiscoverService) check `nsfw_at` themselves.
  Guests opening an NSFW title get `AnimeNsfwGatePage` (sign-in link with `redirect`, noindex);
  signed-in users get the page. Guests' views of public lists and playlists leave NSFW items out.
  Search results are cached 15 min per query, so `SearchController` drops ids that became
  adult/NSFW/hidden since from the cached result. AniList adult titles stay 404 for everyone.
- Inertia 3 (card 3820): `resources/js/ssr.ts` uses stock `render: renderToString` again. The
  Inertia 2.x workaround for `[object Promise]` (#3408, vuejs/core#15769) went with the upgrade:
  v3 awaits the render and builds the `#app` markup as a string. `config/inertia.php` is the v3
  file with AniTrack's values re-applied (SSR off unless `INERTIA_SSR_ENABLED`, bundle
  `bootstrap/ssr/ssr.js`, pages in `js/Pages`); the root view uses `<title data-inertia>`.
  A page without a layout leaves `layout` out (v3's types refuse `layout: false`).
- TypeScript 7 (card 3820): the extension is on TS 6.0, the last JS-based TypeScript. TS 7 has
  no JS compiler API, so `vue-tsc` can't run on it (`typescript/lib/tsc` isn't exported).
  `dependabot.yml` ignores `typescript >=7` for `/chrome-extension` until vue-tsc supports it.
- AniTrack rating (card 4476, flag `anitrack-rating`): the anime page's `anitrack_rating` prop
  is the average of users' list scores (1-10; 0 is "no score"), private entries included,
  removed entries and deleted accounts not, or `null` under 10 scores ("No Rating Yet").
  `App\Services\AnimeRatingService` caches sum + count per anime (`anime:rating:v1:{id}`,
  outside the cached page model); `UserAnimeList` saved/deleted/restored and `User`
  deleted/restored events forget it, so every write path that goes through Eloquent (list
  form, API, MAL import) shows at once. A raw `DB::table('user_anime_lists')` write wouldn't:
  forget the key there. The page's list edits reload `list_entry` and `anitrack_rating`.
  E2E: `anitrack-rating.spec.ts` and `ssr.spec.ts` on the seeded `rated-e2e-show` (8.4,
  10 ratings) and `unrated-e2e-show` (9).
- Workflows (card 7126, `WorkflowsTest`): every action is pinned to a commit with its version behind it (Dependabot moves both), every
  workflow has `permissions`, `${{ }}` goes into a script through `env` only, and releases are made with `gh`, not an action.
- Blog (cards 4477/4479-4481): `blog_posts` (`App\Models\BlogPost`), written by admins at
  `/admin/blog` (`AdminBlogPostController`, admin-only, so no flag; the public pages in 4481
  get one). The body is stored as **Markdown**; `App\Support\BlogMarkdown` renders it with
  league/commonmark GFM, `html_input: strip` and no unsafe links, so pasted HTML or
  `javascript:` links never reach a page. The editor (`Components/BlogEditor.vue`) is TipTap 3
  with `@tiptap/markdown`: it writes the model and never reads it back after mount (reading it
  back raced with typing and dropped keystrokes). Toolbar buttons use `@mousedown.prevent`,
  or the first keys typed after a click land on the button (TipTap refocuses a frame late).
  The create page redirects to the same component (`BlogPostEditPage`), which isn't
  remounted, so the store's `onSuccess` copies the generated slug into the form. Flash
  messages show as the layout's toast (`useFlashToast`), not a page banner. Image-by-URL
  only shows hosts the CSP's `img-src` allows (self, AniList).
  E2E: `blog-admin.spec.ts` (admin writes, toggles Markdown, saves, publishes, deletes).
- Blog images (card 4480): `POST /admin/blog/images` (`AdminBlogImageController`, admin-only)
  takes JPEG/PNG/WebP/GIF up to 5 MB and `App\Support\BlogImages` stores it on the `public`
  disk as `blog/Y/m/<ulid>-<w>x<h>.<ext>`. JPEG/PNG/WebP are re-encoded with GD (needs
  `ext-gd`; CI's setup-php lists it): wider than 1600px is scaled down, EXIF (GPS) is dropped,
  phone rotation applied first. GIFs are stored as uploaded (GD would keep one frame of an
  animation), so a wide GIF keeps its size. Over 30 MP is refused before decoding.
  They're served by `BlogImageController` at `/media/blog/...` (outside the web group: no
  cookie; `Cache-Control: immutable`), so nothing depends on a `public/storage` symlink.
  Forge's zero-downtime deploys share `storage/` between releases by default, so uploads
  should survive a deploy: check that an older upload still loads after the next one.
  `BlogMarkdown` adds `loading="lazy" decoding="async"` to every image and width/height to
  ours, read from the name (no DB). The editor uploads from the "Upload image" button, a paste
  or a drop (rich and Markdown mode) and asks for alt text (the file name as a start). A post's
  `cover_image` holds the disk path (validated: must be an existing upload);
  `BlogPost::socialImageUrl()` is the absolute URL for the public page's OG/Twitter tags (4481).
  Uploads are never deleted (a removed cover or image stays on disk).
  E2E: `blog-admin.spec.ts`' second test makes PNGs with a canvas, uploads by button and paste,
  sets/removes a cover and fetches the image as a guest.
- Public blog (card 4481, flag `blog`): `/blog` (12 a page, newest first; an empty page > 1 is
  404) and `/blog/{slug}` (`BlogController`). The flag is checked in the controller, not with
  `feature:` middleware, because admins always see the pages: drafts and future posts are 404
  for everyone else and show admins a preview banner with `noindex` and no JSON-LD.
  `BlogPost::isLive()` is "published and the date has come". SEO: `<Head>` tags in the Vue
  pages (title/description from the overrides, else title/excerpt/body text; canonical;
  OG `article` + Twitter, the cover as image), and the BlogPosting JSON-LD comes from the
  page's `json_ld` prop, printed by `app.blade.php` (with `JSON_HEX_TAG`), so it's in the
  first HTML with or without SSR. Dates are formatted in PHP (`published_label`) so SSR and
  the browser agree. `BlogMarkdown` turns `#` headings into `<h2>` (the title is the only
  `<h1>`). `/blog/feed.xml` (RSS 2.0, latest 20, `content:encoded`, outside the web group) and
  the sitemap's blog URLs exist only while the flag is on for guests; a saved or deleted post
  clears the cached sitemap (`sitemap:xml`). Footer "Blog" link follows the flag; the admin
  edit page links to the post ("Preview" for drafts).
  E2E: `E2ESeeder` turns `blog` on and seeds `welcome-to-the-anitrack-blog` (published) and
  `unfinished-draft`, so `blog-admin.spec.ts` checks only its own rows. `blog-public.spec.ts`
  (list, post, head tags, feed, sitemap, admin preview) and `ssr.spec.ts` (raw HTML: `<h1>`,
  meta tags, JSON-LD).
- Statistics (card 7037, flag `site-stats`): `/stats` shows totals from everyone's lists (`App\Services\SiteStatsService`, cached an
  hour). Private entries count, closed accounts and removed entries don't, and an anime or genre is only named from 3 people on
  (`MIN_USERS`), so the page can't give a private list away: keep that for anything added there. Rewatches add no time.
- Airing status (card 7773): AniList is asked for RELEASING titles every 6 hours and NOT_YET_RELEASED ones daily. A title that has just
  finished is in neither answer, and the weekly sync leaves finished titles out, so after each complete sync of a status
  `RecheckTitlesThatLeftStatus` asks by id for the titles we still have in it. Titles on a break (HIATUS) have no sync: that job asks
  for all of them daily (card 8328). Tests: `RecheckTitlesThatLeftStatusTest`.
- PrimeVue is gone (card 4272): PrimeVue 5 became a commercial PrimeUI package that needs a
  licence key, so AniTrack moved to its own components. Don't add it back.
- One style (cards 6706 and 6684): the accent is indigo, green only means completed, public or saved. `control-accent`
  (#4f46e5) is a fill under white text; text, thin lines and focus rings use `control-accent-text` (#818cf8), because the
  fill is too dark as a line on a card. Buttons are `AppButton` (42 px, `size="small"` 36 px; with `href` it's a link that
  looks the same), corners 8 px, field outlines `border-control-border` (3:1). `text-gray-500` and `text-gray-600` give
  gray-400 through `--text-color-*` in `app.css`: write `text-gray-400` in new code. Links inside a sentence are
  underlined. Text on a cover needs a dark plate (`bg-gray-950/90`). `contrast.spec.ts` runs axe on every public page.
- Same look, same meaning (cards 6720, 6718, 6685): `ScoreBadge` is the average of a site, the star only your own score. Indigo
  text is a link, never a number. Episode badges say "Ep 12 out" or "Ep 173 next". Titles use `PageHeader` (home, /welcome,
  the anime page and blog posts have their own), and no text is under 12 px. Toggles and tab rows have `aria-pressed`, links to
  the page you're on `aria-current`, and every field a `<label for>` or an `aria-label`. A clickable label right above a slider
  steals taps on phones. `labels.spec.ts` and `contrast.spec.ts` run axe on `PUBLIC_PAGES` (`tests/e2e/axe.ts`): add a new
  public page there. The route list in the HTML has no `methods` (`App\Support\ZiggyScript`), so `route().current()` doesn't work.
- Messages (card 6715): `->with('message', …)` shows as a green toast, `->with('status', 'error')` makes it red. LoginPage and
  ContactPage show theirs on the page. Blog covers have WebP copies at `….png.w640.webp` and `.w1200.webp`, made on the first request.
- Form controls (card 4272): `resources/js/Components/ui` has `AppButton` (label,
  severity primary/secondary/danger, text, outlined, size small, loading), `AppInputText`,
  `AppTextarea`, `AppToggleSwitch` (checkbox with `role="switch"`), `AppPassword` (toggle-mask
  is a labelled Show/Hide password button), `AppProgressBar`, `AppSelect` (combobox +
  listbox; `options`/`option-label`/`option-value`, `show-clear`, `filter`, `invalid`; give it
  an `aria-label`), `AppDialog` (modal, `v-model:visible`, `header`, `#footer` slot; Escape,
  focus trap, scroll lock, focus back to the opener), `AppSlider` (role="slider" handle) and
  `AppToast` (in AppLayout) with `useToast().add({ severity, summary, detail, life })` from
  `composables/useToast.ts` (`createToast()` is installed in `app.ts` and `ssr.ts`, one store
  per app). Their look is in the `--color-control-*` and
  `--color-toast-*` tokens in `resources/css/app.css`.
  `.dark { color-scheme: dark }` there replaces what Aura set, so native controls (date picker
  icons, spinners, scrollbars) stay dark. The Select list and the Dialog are teleported to
  `<body>` only after mount, so SSR output and hydration agree. `data-ui="…"` attributes name
  each part. E2E: `controls.spec.ts` (Select on /anime) and the smoke spec's register test
  (Dialog, Select, Slider, Toast, the filter box on /settings; a separate sign-in would hit
  `throttle:auth`).
- Passkeys (card 4237): laravel/passkeys (server, pinned `~0.3.0`) and `@laravel/passkeys`
  (browser client, `^0.4.1`) replaced the abandoned laragear/webauthn + `@laragear/webpass`.
  The package's routes are off (`Passkeys::ignoreRoutes()` in AppServiceProvider); AniTrack's
  `PasskeyController` uses its actions on its own routes: `GET /passkeys/login/options` +
  `POST /passkeys/login` (guest, `throttle:auth`, JSON `{message, redirect}` with the same
  `redirect`/intended handling as password login) and `GET /settings/passkeys/options` +
  `POST /settings/passkeys` (auth + `password.recent`, card 5529), plus rename/delete under
  `/settings/passkeys/{passkey}` (404 for someone else's). All are CSRF-protected: the
  client sends `X-XSRF-TOKEN` from the cookie. `App\Models\Passkey` is the package's model
  with `user()` including soft-deleted users (the package's `PasskeyVerified` event needs one;
  null was a 500); the controller refuses deleted accounts. `config/passkeys.php` keeps
  laragear's env names (`WEBAUTHN_ID`, `WEBAUTHN_ORIGINS`) and always allows the https origin
  of APP_URL's host (Forge's APP_URL is http://).
  Passkeys registered before the move were copied into `passkeys` by a one-off migration
  (laragear's encrypted PEM turned into a COSE key; Ed25519 rows skipped, since laravel/passkeys
  only verifies ES256/RS256). Those copied records keep laragear's user handle,
  `base64url_decode(<UUID as 32 hex chars>)`, not `getPasskeyUserHandle()`: don't "fix" it, the
  authenticator returns those bytes at sign-in. Card 4533 dropped `webauthn_credentials` and
  removed the copy code (`App\Support\LegacyPasskeys`) and both its migrations; their rows stay
  in production's `migrations` table, which is harmless.
  The `auth` limiter keys its second bucket by email only when there is one: passkey requests
  have none, and `by('')` made every passkey sign-in on the site share one 5/min bucket.
  Tests: `tests/Support/SoftwareAuthenticator.php` signs real assertions (ES256/RS256; key
  generation on Windows PHP needs its `extras/ssl/openssl.cnf`, which the helper finds).
  Its `coseKey()` encodes the key as the browser would at registration. `passkeys.spec.ts` runs on
  `http://localhost` (WebAuthn refuses an IP as RP ID) with a CDP virtual authenticator: a new
  passkey is added, used and removed.
- Search misses (card 5707): `/api/search` never calls AniList inside the request. A miss is
  cached for 10 min (`App\Support\SearchCache`) and queues `SearchAniListForQuery` on `import`
  (at most one per normalised text per 10 min); the response says `pending: true` while it
  runs, and `useAnimeSearch` asks again every 2 s (up to 5 times). The job stores what it finds
  and forgets the cached miss when one of the titles is listable. `AniListClient::interactive()`
  is the fail-fast copy for calls a visitor waits on (`/anime/al/{id}`, the search job): no
  sleep for a rate-limit token, no retry/backoff, 4 s timeout; an empty bucket or a 429 throws
  `AniListRateLimitException`. Mocks of the client need `shouldReceive('interactive')->andReturnSelf()`.
  A MAL import of up to 200 entries runs in the request only when every title is already in
  the catalogue; otherwise it goes to `ProcessMalImport` like a big one.
- Anime page cache (card 5709): `AnimeController::show` caches plain arrays under
  `Anime::pageCacheKey($id)` (`anime:v<n>:{id}`, 1 h; raise n when the cached fields change): the resolved `AnimeResource` (JSON round
  trip, so no nested resource objects keep their models), the season chain, the "similar" cards
  and the OG text. Use `Anime::pageCacheKey()` to forget it, never a literal key. Per view only
  route binding, the viewer's list entry, the rating and one id lookup that drops similar titles
  hidden/NSFW/adult since the fill run; `is_adult`, NSFW and hidden are checked on the live row
  every view. A big synthetic franchise went from 855 KB serialized and 19 queries per cached
  view to 81 KB and 3 (`AnimePageCacheTest`).
- Server-side aggregates (card 5717): `/people` sorts by the stored `people.role_count` (roles on
  listable anime: not adult, NSFW or hidden), refreshed hourly at :25 by
  `people:refresh-role-counts` (chunked UPDATEs) and once by its migration; a title hidden in
  the admin drops out of the counts on the next run (person pages count live). Mood shelves
  (`/api/discover/mood/{slug}`) are cached an hour (`DiscoverService::moodCacheKey`); the admin's
  hide/NSFW actions call `forgetMoodCaches()`. `Anime::nextAiringEpisode` is a one-of-many
  (earliest future airing, ties by id) on an `(anime_id, airs_at)` index, so eager loading reads
  one row per anime. `ssr.ts` listens on 127.0.0.1 in cluster mode (one worker per CPU;
  `INERTIA_SSR_CLUSTER=false` turns it off; local E2E does, CI doesn't). The daemon only picks
  that up when it restarts on the new bundle.
- Lighter pages (card 5710): no axios. `resources/js/lib/http.ts` is a small fetch wrapper with
  axios' shape (`http.get(url, { params, signal })`, `http.post(url, body)`, `{ data }` back,
  `isHttpError(e)` and `e.response.status/data`); it sends `X-Requested-With`, JSON and the
  `X-XSRF-TOKEN` cookie header. The Inertia `ziggy` prop is only on first loads (only the SSR
  server reads it; the browser uses `@routes`), and non-admins get Ziggy's `public` group
  (`config/ziggy.php`: no `admin.*`/`horizon.*`, `App\Support\ZiggyGroup`). The browser keeps the
  route list of the page it first loaded, so admin pages must open with a full page load: the
  navbar's Admin link and the blog's "Manage posts" are plain `<a>`, and a password sign-in whose
  target is under /admin answers `Inertia::location()` (409 + full load). Don't turn those into
  `<Link :href="route('admin...')">`: for an admin who signed in from a guest page, `route()`
  throws. The browse filter options have their own address (card 6406). Cover art:
  `<link rel="preconnect" href="https://s4.anilist.co">` and `fetchpriority="high"` on the
  detail cover. E2E: `lighter-pages.spec.ts` on the seeded `kumo-e2e-show` (Kumo Genre/Studio).
- Big lists (card 5718): My List and the public list draw 120 entries at a time with a "Show
  more" button (`composables/useRenderLimit.ts`; SSR renders the first slice). The tabs, filters,
  sort and stats still use every entry, so My List still gets the whole list (the public one: card 7112), as
  `ListPageEntryResource` (only the anime fields those pages use). `/api/v1/list` pages only when
  asked (`page`/`per_page`, max 500, default 100, with `meta`); without them it returns the whole
  list with the full card, as older extension versions expect. A 2,000-entry public list went
  from 3.67 MB HTML / 2.2 s TTFB to 1.84 MB / 1.5 s locally (most of what's left is the JSON).
  E2E: `big-list.spec.ts` on the seeded `shelf-e2e` (125 entries).
- Slow 3G numbers (card 6402, tracker 6401): `scripts/measure-3g.mjs` times home, /anime, an anime
  page, /seasonal, /top, /top/popular and /schedule through its own 400 kbps / 400 ms proxy, as a
  phone with a 4x slower CPU and an empty cache. "Read" = a heading is on screen; "use" = the
  `anitrack:ready` mark (`app.ts`, right after `app.mount`). Against the live site run the
  "Measure on slow 3G" workflow (by hand, ~30 min; the table is in the run summary). Google's
  collection hosts are refused by the proxy, so runs never count as visits. `--no-images` shows what the covers
  cost and `--no-google` halves the time; `--pages` lets you run one process per page side by side. Against a local
  server the proxy compresses text itself, as production does.
- Covers (card 6407): use `Components/CoverImage.vue` inside a box with a fixed size, never a bare
  `<img loading="lazy">`: Chrome starts lazy images up to 2,500 px early on slow connections.
  It downloads a cover once it's on screen (800 px ahead after the first scroll,
  `useNearScreen.ts`) and shows `cover_image_color` until then. `eager` puts the image in the server
  HTML: only the first phone row (two). Phones still download it only once the page can be used (card 6509: with
  pictures refused, /anime was usable 1.1 s sooner on slow 3G), wider screens right away; a noscript copy covers
  visitors without JS. E2E: `ssr.spec.ts`. Size: `cover_image_medium` (100 px, ~19 KB) for thumbnails,
  `cover_image_large` (230 px, ~83 KB) for cards. The anime banner is for 768 px and up only
  (Shay, card 6428): phones never download it and keep the colour gradient. E2E: `covers.spec.ts`.
- Lighter shared JS (card 6404): no Pinia, no TanStack Query. `lib/query.ts` (`useQuery`: a key, a
  fetcher, staleTime, optional refetch; nothing during SSR) and `lib/mutation.ts` (`useMutation`:
  `mutate` with onSuccess/onError, `mutateAsync`, `isPending`) cover what the app used.
  `app.blade.php` passes the current page to `@vite` as well, so its chunk is preloaded with
  `app.ts` (a missing page file falls back to `app.ts` alone). Ziggy stays: 211 `route()` calls
  for about 6 KB compressed.
- Parts that load when opened (card 6405): use `Components/ListEntryDialog.vue`, never
  `ListEntryModal.vue` directly: a static import puts 8 KB (dialog, select, slider) back on the anime page.
  `lib/lazyPart.ts` (`useLazyPart(() => import(...))`) gives loading, failed and ready; the second failed
  try reloads the page, because a deploy removes the old files. The /anime filter sidebar was tried and left
  as it is: SortBar needs the same select, so it saved 0 KB, and all of /anime's start-up code runs in
  about 8 ms on a 4x slower CPU. Don't use Vue's `defineAsyncComponent` in the browser for small parts:
  it adds 640 bytes to the code of every page. E2E: `lazy-dialog.spec.ts`.
- CSS on a first visit (card 6510): `App\Support\PageStyles` prints the app stylesheet inside the HTML (`<style data-file>`)
  unless the plain cookie `styles` names the current file. `lib/keepStyles.ts` downloads the file once the page has settled and
  sets that cookie, so later pages link to it from the cache; a deploy with new CSS starts over. It saves a round trip:
  about 0.8 s to read on slow 3G. `Tests\TestCase` turns Vite off; `PageStylesTest` turns it on.
- Size limits (card 6408): `tests/e2e/size-limits.json` holds each public entry page's limits: compressed HTML, CSS
  and JS bytes, and the number of JS files. `size-limits.spec.ts` runs in the required E2E job (project `ssr`, phone
  screen), so a page over a limit can't merge; the message names the page, the limit, the size and the files that
  grew. First try to make the page lighter: `useLazyPart` for hidden parts, fewer props, a smaller package. If the
  extra weight is worth it, run `npm run build && UPDATE_SIZE_LIMITS=1 npx playwright test --project=ssr size-limits`
  and commit the JSON, so the raise shows in the PR (say why there). JS sizes match the live site within 2%; the HTML
  is smaller than live, because the E2E data has few titles. Google's script waiting for the page is `google-tag.spec.ts`.
- Too many JS files on a page: helpers of a few hundred bytes that several pages share go into one `shared` file
  (`SMALL_SHARED` in `vite.config.ts`). Add a new one there before raising `jsFiles` (card 6679).
- Smaller HTML (card 6406): the route list is printed once, by `@routes`. `ziggy.skip-route-function` keeps Ziggy's
  19 KB `route()` out of it (`app.ts` puts the bundled one on `window`), `ssr.ts` takes the `ziggy` prop out before
  the page data is written, and `app.blade.php` does the same when SSR doesn't answer. A route name our JS uses but
  `config/ziggy.php` leaves out fails `LighterPagesTest`. Pages get only the card fields they read:
  `App\Support\CardFields` and `AnimePageFields`, with matching types (`GridCard`, `BrowseCard`, `RankedCard`,
  `RowCard`, `AnimeDetail`) so reading a field that isn't sent doesn't compile. Resources and caches stay complete
  (the public API uses them). `/api/anime/filters` has the genre and studio lists (11 of /anime's 28 KB);
  `useFilterOptions` asks once the filters are on screen.
- Server HTML and the first browser render must agree: use `useCountdown()` (its `now`, `formatLocalDate`,
  `formatLocalTime`) for anything relative to now or in local time, never `Date.now()` in a template. It starts from
  the shared `server_now` prop and UTC, and switches to the visitor's clock and zone after mount. Numbers need
  `toLocaleString('en-US')`, date-only values `timeZone: 'UTC'` (ESLint refuses a bare `toLocaleString()` in templates, admin pages excepted). `ssr.spec.ts` loads the public pages as a German
  visitor in Honolulu with a wrong clock and fails on "Hydration completed but contains mismatches".
- Time zones (cards 6663, 6664): `useCountdown()` gives the viewer's `timeZone` (the account's, else the browser's; UTC in
  the server HTML for guests) and formats in it. `/schedule` sends `slots` and the page puts them under local days with
  `lib/timeZones.ts`; a guest's zone is unknown to PHP, so they get every hour that is in the week anywhere, and around Sunday
  night two possible Mondays. `users.timezone_chosen_at` is null while nobody picked the zone: a UTC account like that is asked
  once on /schedule (`TimeZoneQuestion.vue`). Never change someone's zone without a yes. Only you see it on your profile.
  E2E: `openSchedule()` in `schedule.spec.ts` fixes the clock and the shows.
- Air dates (card 6691): `aired_from`/`aired_to` hold the first day of what AniList knows, `*_precision` ('day', 'month', 'year')
  says how much of it is real. Never print the columns: `App\Support\AirDates::describe()` gives the page "July 2027".
  `anime:fill-date-precision` (hourly) asks about older rows on the 1st of a month until none are left. Episodes without a date
  that must have aired are marked by `AnimePageFields`; the public API still says `unknown`.
- Airings (card 6683): `AiringScheduleStore` is the only way to write `airing_schedules`. AniList gives an airing a new id
  when it plans an episode again, so the store removes the row with the old one; `(anime_id, episode)` is unique. The hourly
  sync asks for 14 days, so next week is complete.
- The public/private switch (card 6662) saves by itself through `useListVisibility()` and `PATCH /settings/list-visibility`,
  on My List and in Settings. "Save Profile" doesn't send it. Show anything that depends on it from `savedPublic`.
- Changing list entries (cards 6666, 6667, 6714, 6672): pages show `currentEntries(props.entries)` or `currentEntryFor()` from
  `lib/listEntries.ts`, never the prop itself, and change entries with `useListEntries()` (+1, status) or
  `useListMutations()` (the dialog). A change shows at once, is saved in order per entry, and goes back with a toast when it
  fails; nothing is reloaded. What is still waiting when the page is left goes out on `pagehide`, with `keepalive`
  (card 7024, `list-leaving.spec.ts`): always send the number or status to end up with, never "one more". My List settles its order when someone picks a tab, sort or filter, so cards don't move under a
  finger. A +1 button at the last episode is `aria-disabled`, not `disabled`, which would drop the focus.
  `AppButton :loading` keeps its width and focus and swallows presses. The pressed look of all buttons is one rule in
  `app.css`. A failed Inertia request shows one toast (`networkError` in `app.ts`). E2E: `list-actions.spec.ts`; use its
  `trackSaves()`, since `networkidle` doesn't wait after the first load.
- List rules (cards 6668, 6677, 6673): `UserListService` completes an entry only when that save raised the progress to the
  total and nobody picked another status in it; a save with only a higher progress moves a planned or ready title to Watching
  (`useListEntries.addEpisode` shows the same before the answer: keep the two alike). Add and edit share `ChecksListEntry`
  (episode limit, date order, messages); the dialog shows a 422's messages at the field. Show and add up episodes with
  `watchedEpisodes()` / `sumWatchedEpisodes()`: some old rows are over the total. Remove is a soft delete with Undo
  (`POST /api/list/{entry}/restore`). Toasts take an `action` and stay while they have the pointer or the focus.
  E2E: `list-rules.spec.ts`.
- Home's "Continue watching" (card 6679, flag `continue-watching`): `UserListService::continueWatching()`, drawn by
  `ContinueWatchingRow.vue`, which downloads only when the page got entries. The `continueWatching` prop is left out for guests
  and empty lists. The order is settled when the row appears. E2E: `continue-watching.spec.ts`.
- Sideways rows (card 8017) use `Components/CardRow.vue`: no scroll bar, arrows for a mouse, a fade where there is more. E2E: `card-rows.spec.ts`.
- The front page's text (card 8020) is `TrackerIntro.vue`, for visitors only: every sentence says what the site does today, so change it with the
  feature. `/welcome` has no links to it, so text for search engines goes on `/`. E2E: `ssr.spec.ts`.
- One front page (card 8607, flag `one-front-page`): visitors get `DiscoverPage` with `forVisitors`, which puts trending titles first and
  `FrontPageText` (the words of /welcome, then `TrackerIntro` without its middle part) last. On for everyone: /welcome answers 301 to `/`. On for one
  person: they see that page at /welcome, because signed-in people keep their own front page. Once it stays on, `WelcomePage`, its
  controller's rest, the middle part of `TrackerIntro` and the flag `landing-page` can go, and the `js` limit of `/` back from 106000 to 105000. Tests: `FrontPageForVisitorsTest`, `ssr.spec.ts`, `new-people.spec.ts`.
- Share previews (card 6716): the root view prints every `og:*` and `twitter:*` tag from `App\Support\ShareTags`; never write
  them in a page's `<Head>`. A page's own title, description and canonical link are picked up from the SSR head. Call `ShareTags::set()` in
  the controller when the page has a picture or a better text, never for something private. The site's picture comes from
  `node scripts/share-picture.mjs`; a new one gets a new file name. They only change on a first load, not on Inertia visits.
- Shiori (card 6722) is AniTrack's one mark: both headers, the icons, the picture for shared links and the extension. `node scripts/icons.mjs`
  makes all icon files from `resources/brand/shiori-icon.jpg`; a new face gets new file names, since browsers keep icons. Her persona, prompts
  and other pictures are in the control repo, `ops/anitrack-mascot/`. Her pictures on the site are in `public/shiori/` (card 7082, no flag, Shay's choice):
  the 404 page, and `ShioriBanner.vue` on home (by date) and /seasonal (by season). `App\Support\ShioriPicture` picks the name. A new
  picture gets a new file name.
- Text from the address goes through `App\Support\QueryText` (an array counts as nothing typed), and `InputTypesTest` has a table of
  odd input for every page and form: add yours (card 7112). `current_password` needs `bail`, or an array reaches the hasher. Limits: 200
  playlists an account, 500 titles a playlist (`Playlist::MAX_*`). A public list sends 500 titles and the page fetches the rest
  (`/user/{name}/list/entries`); `/api/v1/list` without paging stays whole for the extension.
- Playlists (card 6675): the slug is made once, so a rename keeps the address. Title, description and Public need Save; the items
  save by themselves, one request after the other (`saveItems` in `PlaylistEditPage.vue`), since a new order has to match the items.
  E2E: `playlists.spec.ts` as `playlist-e2e`.
- My List under SSR (card 6282): the Share link is `route('profile.list', …)`, never `window.location`,
  and the first status tab comes from `page.url`, so the server and the browser draw the same list.
  `ssr.spec.ts` signs in as `shelf-e2e` and checks `/list` and `/list?status=watching`.
- My List and the public list (cards 6674, 6676, 6711, 6712) are the same parts: `useListView` (state), `ListToolbar`, `ListEntries` and the
  three `Library*` views, `readonly` for visitors. The tab, search, genres, sort, view and "Show more" are in the address, spelled exactly as
  Laravel spells it (`queryString()`): with another order or escaping, Inertia sees a new page on a reload and goes to the top. Only the
  first visit without `view` reads `localStorage`. The first title has to start in the top half of a 1366x768 screen and the top 60% of a phone.
  E2E: `list-views.spec.ts` as `shelf-e2e`, whose list has 18 genres.
- Touch (card 6686): `AppSlider` listens in a 44 px box around its line, and a finger sets the value on release, so scrolling over it changes nothing.
  Buttons people press often are 40 px high on phones (`h-10 sm:h-8` or `max-sm:min-h-10`), and app.css gives small fields 16 px text there.
  `touch.spec.ts` runs axe's `target-size` on My List, its dialog and Settings.
- Stored pages (card 6475): on Dec 22, 2026 a Cloudflare rule made browsers keep every page for a year.
  `ClearStoredPages` (first in the web group) sends `Clear-Site-Data: "cache"` once per browser, marked by
  the plain cookie `pages-cleared`. It stops by itself on 2027-12-23; delete the class after that.
- List statuses: `LIST_STATUSES` in `resources/js/types/list.ts` is the one order for every tab row and menu (card 6640),
  the same as `UserAnimeList::STATUSES`; the extension's menu is by hand in `ListEntryCard.vue`. "Ready to Watch" (card
  6603) is something downloaded but not started. MAL has no such status: it's exported as "Plan to Watch", and importing
  that doesn't undo it. E2E: `ready-to-watch.spec.ts`, on the empty list of `offline-e2e`.
- MAL import (card 6678): `MalImportService::importEntries()` does the work for a small import (in the request) and for
  `ProcessMalImport` (queued: over 200 titles, or one we don't have yet). Titles on the list are skipped unless "Overwrite"
  is ticked; then an empty score, date or note in the file keeps ours. `App\Support\RunningImport` holds a queued import's
  state per user, so `/import` finds it again. E2E: `import.spec.ts` (the queue runs at once there, so a long import's
  answers come from the spec).
- List scores are whole numbers from 0 to 10, stored, sent and shown the same (card 6634); only AniList's own scores
  on `anime` are 0-100. The extension checks its score field in `chrome-extension/src/lib/score.ts` (`npm test` there).
- Header (cards 6665, 6670): use `useDisclosure('<template ref>')` for any button that opens a menu or panel: Escape gives
  focus back, and leaving the box or following a link closes it. Don't close on blur with a timer: it threw keyboard users
  out. `SearchBar.vue` is in every page's header, so it holds only the form; the list (`SearchSuggestions.vue`) downloads
  on focus. E2E: `header.spec.ts`.
- Browse (cards 6707 to 6713): the first render only uses what the server knows (`usePage().url`); the saved view is read in
  `onMounted`. `EmptyState.vue` is the one look for "nothing here"; pass `failed` when the request itself failed, so it never
  reads as "no results". Lists beside a button use `placeNear` / `onViewChange` (`ui/splitAttrs.ts`, so not every page downloads them): they fit the screen and
  move along with a scroll, as a phone's keyboard scrolls the page. E2E: `browse.spec.ts`; the reload cases need SSR (`ssr.spec.ts`).
- Coming back after signing in (card 6688): login and sign-up links take `signInQuery(page.url, page.component)`
  (`lib/signInQuery.ts`); the server only accepts paths on this site (`RedirectPath`). `AppButton` with `href` is a link
  that looks like the button. E2E: `new-people.spec.ts`.
- Account forms (cards 6687, 6689): `Components/ui/AppField.vue` ties a label, hint and error to one control, and
  `composables/useFormErrors.ts` clears an error when its field is edited and moves to the first one after a failed save.
  A page form's rate limit uses `->response(TooManyTries::response(...))`: it goes back to the form with a `throttle` error
  (JSON and API callers still get the 429). Emails are stored in lowercase by the `User` model. `Password::defaults()` is
  8 characters plus `App\Rules\NotCommonPassword`, a list in the code. "Keep me signed in" is Laravel's remember cookie; a
  password change rotates `remember_token` and gives the current browser a new cookie.
- Passkeys in the email field (card 6695): `/login` calls `Passkeys.autofill()` as it opens, so the challenge request has its
  own limit (`throttle:passkey-options`) and doesn't use up sign-in tries. In E2E a virtual authenticator answers that at once
  and signs in: a spec about the button switches it off (`isConditionalMediationAvailable`, `passkeys.spec.ts`).
- Deleting your own account (card 6697, flag `account-deletion`): `AccountDeletionService`. Closing soft-deletes the user
  and sets `users.closed_at`; signing in within 14 days leads to `/restore-account`; `accounts:erase-closed` (daily) erases
  it after that. Delete in Admin (card 6933) does the same with `closed_by_admin`: an email goes out, `/restore-account` then only
  offers a download (`AccountDataExportService`), and nobody can bring it back. Accounts an admin deleted before Dec 25, 2026 have no
  `closed_at`, and nothing restores them. Only `accounts:erase-old-deleted` erases them (card 7108): it lists them, and
  erases only with `--erase=<number on the list>`. It is run by hand, never by the schedule or a deploy. Links in emails: `App\Support\SiteUrl`. A new table with user
  data needs a cascading foreign key, or a line in `erase()`: `AccountDeletionTest` finds every `user_id` column by itself, but
  not other links (`features.scope`, tokens, reset tokens). Admins can't close their own account.
- Forgot password (card 6669): the request only queues `SendPasswordResetLink`, so known and unknown addresses get the same
  answer in the same time; `/reset-password` has one message for every failure. The link is built from `APP_URL` (https on
  the live site), never the Host header. Pages with passwords, tokens or other people's details get no Google or ad
  script and no Google hosts in their policy (`App\Support\OutsideScripts` has the list; a new page like that goes on it, card 7164).
  `OwnDocument` makes a visit between the two kinds of page a full page load.
  `App\Support\MailDelivery` tells visitors when a live site still has the `log` mailer, or one that can't be built, such as
  `ses` without its package (card 9109). E2E: `forgot-password.spec.ts`
  (seeded token) and `account-forms.spec.ts`.
  One link at a time per address: another request is dropped without saying so until the first ends (`throttle` in `config/auth.php`, card 7157).
  A reset also deletes the account's passkeys (card 7109), because a passkey signs in without the password. A password change in Settings keeps them.
- Emails (card 9112): one look for all of them, Laravel's own included, in `resources/views/vendor/mail` (only the changed parts; the rest comes from
  the framework). Dark in light mail apps too, like the site. Colours are written out in `html/themes/default.css`, because mail apps know no
  variables. One picture, from our own site, and the mail reads the same without it: `public/icons/shiori-96.jpg` (Outlook shows no WebP). Mails link to it
  for years, so keep that file when the mark changes. What people typed goes inside an HTML block such as `<div>`, where Markdown isn't read.
  A new email goes in `MailLookTest`, which fails without it.
- Confirming an email address (card 7150, flag `email-verification`, for everyone or nobody; never for one person, because signing up
  comes before there is an account): the rules are in `App\Support\EmailProof`. Only a sign-up made with the flag on has something to
  prove: `users.email_unverified_since`. Empty means fine, and it is for every account from before. Never ask `email_verified_at`:
  it was never filled in. Until then there is no passkey, token, extension or AI app (middleware `verified`), the contact form asks for the captcha,
  and scores don't count; a list works. Signing up signs nobody in and answers the same for an address with an account, whose owner
  gets an email. A new address waits in `pending_email` until its link is opened. A link only works for someone signed in to the account it
  is for. A password reset counts as proof. E2E: `confirm-email.spec.ts` has the flag on only for itself.
- Sentry (card 7114): `App\Support\SentryScrubber` takes reset tokens, query strings, bodies, cookies, function arguments and
  SQL values out of every event. `SentryScrubberTest` runs the real SDK with a transport that keeps the events. Only Forge has a DSN.
- Search (card 6680): a miss gets "Did you mean ...?" from `CloseTitleSearch`: the words of all titles, per length, in the
  cache with their anime ids, compared with `levenshtein`. No extra service and no second read of the table. `search:refresh-words`
  renews the list daily; without it the first miss collects it (~0.2 s for 20,000 titles). The search's `total` comes from
  `COUNT(*) OVER ()` in the same query, because a second count took as long as the search. Timed on MySQL 8.4 with 20,625
  made-up titles: about 45 ms before, 50 ms after, for a search that isn't cached yet.
- Browse sorts (card 6681): `-aired_from` (Newest) leaves out what hasn't aired, `upcoming` is only that. Paginated public
  pages call `LastPage::orRedirect()`, so a page past the end goes to the last one. E2E: `search.spec.ts`.
- Several filter values (card 6682, flag `multi-filters`): genres match all, formats, statuses and studios any, with commas in the
  address; `year_from` / `year_to` is the range, and an old `season_year` link becomes a range of one year. The server takes these
  with the flag off too; the flag only changes the controls. They download on their own (`MultiFilters.vue`), because /anime
  is close to its size limit. The query builder splits every filter at commas, so a filter callback can get a list.
- Signing in to the Chrome extension (card 7098): its service worker opens `/extension/connect` with `chrome.identity`, the person approves, and
  a one-time code (`App\Support\ExtensionSignIn`: a minute, once, PKCE) is swapped for a normal API token at `POST /extension/token`. The return
  address must be one of the two ids in `config/extension.php`, which belong to the keys in `chrome-extension/keys.json`: changing a key signs
  everyone out of that build. No flag of its own; `public-api` covers it. E2E with the built extension in a real Chromium: `extension.spec.ts`,
  only with `E2E_EXTENSION=1` (the `Extension E2E` job in `extension-ci.yml`; here after `npm run build:dev` in `chrome-extension`; a release build only talks to anitrack.app, by its manifest, its content
  security policy and `src/lib/server.ts`, card 7170).
