import { defineConfig, devices } from '@playwright/test';
import { generateKeyPairSync } from 'node:crypto';
import { tmpdir } from 'node:os';
import { join } from 'node:path';

const port = Number(process.env.E2E_PORT ?? 8765);
const baseURL = `http://127.0.0.1:${port}`;

// A second server with the Google tag switched on, for google-tag.spec.ts only.
// The spec intercepts every request to Google, so CI never records a visit.
const gtagPort = port + 1;
const gtagURL = `http://127.0.0.1:${gtagPort}`;

// A third server with Inertia SSR on, talking to the built bootstrap/ssr/ssr.js on
// its own port, for ssr.spec.ts and size-limits.spec.ts. Needs `npm run build` first, like every spec.
const ssrPort = port + 2;
const ssrURL = `http://127.0.0.1:${ssrPort}`;
const ssrNodePort = Number(process.env.E2E_SSR_NODE_PORT ?? 13716);

// Signing in to /mcp needs a key pair (mcp.spec.ts, card 7046): a new one for every run.
const mcpKeys = generateKeyPairSync('rsa', {
    modulusLength: 2048,
    publicKeyEncoding: { type: 'spki', format: 'pem' },
    privateKeyEncoding: { type: 'pkcs8', format: 'pem' },
});

// Env beats `.env` in Laravel: point the app at a throwaway SQLite file and
// switch off everything that would reach a real service (Redis, Sentry, AdSense ads).
const appEnv = {
    E2E_PORT: String(port),
    APP_ENV: 'e2e',
    APP_DEBUG: 'true',
    APP_URL: baseURL,
    DB_CONNECTION: 'sqlite',
    DB_DATABASE: process.env.E2E_DB ?? join(tmpdir(), 'anitrack-e2e', 'e2e.sqlite'),
    // The throwaway database, so a run never sees what an earlier one cached
    // (storage/framework/cache outlives the run; the anime page caches for an hour).
    CACHE_STORE: 'database',
    QUEUE_CONNECTION: 'sync',
    SESSION_DRIVER: 'file',
    SESSION_DOMAIN: 'null',
    SCOUT_DRIVER: 'collection',
    MAIL_MAILER: 'array',
    INERTIA_SSR_ENABLED: 'false',
    SENTRY_LARAVEL_DSN: '',
    // A made-up client and slot with the `ads` flag off (never seeded on): the
    // page carries the verification meta tag but no loader (adsense.spec.ts, card 5715).
    ADSENSE_CLIENT: 'ca-pub-0000000000000000',
    ADSENSE_SLOT: '0000000000',
    GOOGLE_ANALYTICS_ID: '',
    // Cloudflare's published test keys: the captcha always passes (card 7134).
    TURNSTILE_SITE_KEY: '1x00000000000000000000AA',
    TURNSTILE_SECRET_KEY: '1x0000000000000000000000000000000AA',
    LOG_CHANNEL: 'single',
    PASSPORT_PRIVATE_KEY: mcpKeys.privateKey,
    PASSPORT_PUBLIC_KEY: mcpKeys.publicKey,
    // The suite signs in and registers several times a minute from one IP;
    // production allows 5 (config/auth.php), and Pest covers the throttle.
    AUTH_THROTTLE_PER_MINUTE: '60',
    // passkeys.spec.ts runs on http://localhost: WebAuthn refuses an IP as RP ID.
    WEBAUTHN_ID: 'localhost',
    WEBAUTHN_ORIGINS: `http://localhost:${port}`,
};

const gtagEnv = {
    ...appEnv,
    E2E_PORT: String(gtagPort),
    APP_URL: gtagURL,
    DB_DATABASE: join(tmpdir(), 'anitrack-e2e', 'e2e-gtag.sqlite'),
    // The production ID, so the real tag runs with its real destination. The Ads ID is
    // set to prove it does nothing (card 6403).
    GOOGLE_ANALYTICS_ID: 'G-4K6RNYTM27',
    GOOGLE_ADS_ID: 'AW-18128258525',
};

const ssrEnv = {
    ...appEnv,
    E2E_PORT: String(ssrPort),
    APP_URL: ssrURL,
    DB_DATABASE: join(tmpdir(), 'anitrack-e2e', 'e2e-ssr.sqlite'),
    INERTIA_SSR_ENABLED: 'true',
    INERTIA_SSR_URL: `http://127.0.0.1:${ssrNodePort}`,
};

export default defineConfig({
    testDir: 'tests/e2e',
    fullyParallel: false,
    workers: 1,
    retries: process.env.CI ? 1 : 0,
    reporter: process.env.CI ? [['list'], ['html', { open: 'never' }]] : 'list',
    use: {
        baseURL,
        trace: 'retain-on-failure',
        screenshot: 'only-on-failure',
    },
    projects: [
        { name: 'chromium', use: { ...devices['Desktop Chrome'] }, testIgnore: /(google-tag|ssr|size-limits|extension)\.spec\.ts/ },
        // The built Chrome extension (card 7098). Needs the whole browser, so extension-ci.yml runs it on its own.
        ...(process.env.E2E_EXTENSION ? [{ name: 'extension', testMatch: /extension\.spec\.ts/ }] : []),
        {
            name: 'google-tag',
            use: { ...devices['Desktop Chrome'], baseURL: gtagURL },
            testMatch: /google-tag\.spec\.ts/,
        },
        {
            name: 'ssr',
            use: { ...devices['Desktop Chrome'], baseURL: ssrURL },
            testMatch: /(ssr|size-limits)\.spec\.ts/,
        },
    ],
    webServer: [
        {
            command: 'node tests/e2e/serve.mjs',
            url: `${baseURL}/up`,
            timeout: 120_000,
            reuseExistingServer: false,
            env: appEnv,
        },
        {
            command: 'node tests/e2e/serve.mjs',
            url: `${gtagURL}/up`,
            timeout: 120_000,
            reuseExistingServer: false,
            env: gtagEnv,
        },
        {
            command: 'node bootstrap/ssr/ssr.js',
            url: `http://127.0.0.1:${ssrNodePort}/health`,
            timeout: 30_000,
            reuseExistingServer: false,
            // Cluster mode forks one worker per CPU: CI's runner has 4, this
            // PC 24 shared with other runs, so local E2E uses one process.
            env: { INERTIA_SSR_PORT: String(ssrNodePort), INERTIA_SSR_CLUSTER: process.env.CI ? 'true' : 'false' },
        },
        {
            command: 'node tests/e2e/serve.mjs',
            url: `${ssrURL}/up`,
            timeout: 120_000,
            reuseExistingServer: false,
            env: ssrEnv,
        },
    ],
});
