# AniTrack Chrome Extension

MVP Chrome extension for AniTrack. Lets a signed-in user quickly search anime, add them to their list, and log episode progress without leaving their current tab.

## Features (MVP)

- "Sign in with AniTrack" opens the site (`/extension/connect`), where the person approves the extension. A one-time code comes back and is swapped for a Sanctum bearer token at `POST /extension/token`. The extension never sees a password.
- "Watching" tab: current in-progress entries with a one-click **+1 episode** button. The backend auto-marks entries completed when progress reaches total episodes, so those entries drop off the Watching view automatically.
- Expandable details on each entry: change status, set score (0–10), or remove from list.
- "Search" tab: debounced search against `/api/v1/anime/search`, with one-click add to `watching` or `plan_to_watch`.
- Sign out revokes the current token server-side.

## Requirements

- The `public-api` Pennant flag has to be on for the account (on for everyone on the live site).
- The Laravel backend must allow CORS for the extension's origin on `/api/*` (see the root project's `config/cors.php`).

## Local development

```bash
cd chrome-extension
npm ci              # exactly what package-lock.json says, with Node 24
npm run dev         # vite build --watch -> dist/
```

Then in Chrome:

1. Open `chrome://extensions`.
2. Enable **Developer mode**.
3. Click **Load unpacked** and select `chrome-extension/dist`.

The dev server defaults to `http://localhost:8000` for the API. The service worker runs the sign-in (`background/service-worker.ts`), because Chrome closes the popup when the sign-in window opens.

The `key` in the manifest gives the extension the same id on every computer. The site only signs in the two ids in `keys.json` (`config/extension.php`): the stable build and "AniTrack (Dev)", which has its own so that both can be installed. Only the public keys are kept: the private ones were thrown away, as an unpacked extension doesn't need them.

Use the **Advanced settings** toggle on the login screen to point it elsewhere: any https address, or plain http on your own machine. Only development builds (`npm run dev`, `npm run build:dev`) have it. Every other build talks to anitrack.app alone, by its host permissions, its content security policy and `lib/server.ts`.

## Production build

```bash
npm run build       # type-checks + builds dist/
npm run stable      # checks that dist/ is fit to give to people
```

The zips people install come only from the two workflows below, never from a build on somebody's own computer.

## Releasing

Two workflows drive releases:

### Dev builds — `.github/workflows/extension-dev-release.yml`

Rolling prerelease, auto-published on every push to `main` that touches `chrome-extension/**` (or triggered manually via "Run workflow" in the Actions tab).

- Version is `<manifest.version>.<run_number>` (e.g. `0.1.0.47`) so Chrome treats each build as a new version.
- Extension is renamed to **AniTrack (Dev)** so it can be installed side-by-side with a production build.
- Published as a prerelease under the fixed tag `extension-dev-latest` — the tag is overwritten each run, so the download URL is stable.

### Stable releases — `.github/workflows/extension-release.yml`

A new version number is a release.

1. Raise `version` in `public/manifest.json` and `package.json` (the same number, e.g. `0.1.0` → `0.2.0`).
2. Merge it to `main`.

The workflow tests and builds, tags `extension-v0.2.0` and publishes `anitrack-extension-VERSION.zip` with the install steps from `INSTALL.md` and the changes to `chrome-extension/` since the last release. A version that is out already is left alone. The [downloads page](https://punterdigital.github.io/personal-apps/#anitrack) shows the newest one after its next rebuild (daily, or by hand).

Both workflows build in a job that can only read the repository, and publish from a second one that runs no package. Every release since January 2027 has a `.sha256` file, and GitHub's record of which workflow and commit made the zip:

```bash
sha256sum -c anitrack-extension-VERSION.zip.sha256
gh attestation verify anitrack-extension-VERSION.zip -R PunterDigital/anime-list
```

It isn't in the Chrome Web Store. Once it's listed and there are API credentials in the repository secrets, add an upload step there.

## Project layout

```
src/
  popup/            Vue 3 popup (entry: index.html + main.ts)
    views/          LoginView, WatchingView, SearchView
    components/     ListEntryCard, SearchResultCard
  background/       Manifest V3 service worker
  lib/              api client, chrome.storage helpers, config
  types/            TypeScript mirrors of API response shapes
public/
  manifest.json     the release manifest; vite.config.ts adds localhost for development
  icons/            made by scripts/icons.mjs in the repo's root
```

## Notes

- Types in `src/types/api.ts` are kept **manually in sync** with the Laravel API Resources in the parent project (`app/Http/Resources/`). If you change a resource, update the TS type in the same commit.
- `chrome.storage.local` stores the bearer token and API base URL. The service worker is ephemeral — don't cache auth state in module scope.
- On a `401` response the API client clears local auth, which flips the popup back to the login view on next render.
