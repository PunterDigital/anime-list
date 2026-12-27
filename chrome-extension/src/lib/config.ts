// API base URL resolution. Defaults to localhost in dev; prod builds should
// override via build-time env or the in-extension settings screen (future work).
const DEV_DEFAULT = 'http://localhost:8000';
const PROD_DEFAULT = 'https://anitrack.app';

export function defaultApiBaseUrl(): string {
    return import.meta.env.DEV ? DEV_DEFAULT : PROD_DEFAULT;
}

/** Only builds that may reach your own machine can point at another server; the stable one can't. */
export function canChangeServer(): boolean {
    return (chrome.runtime.getManifest().host_permissions ?? []).some((host: string) => host.includes('localhost'));
}

export const DEVICE_NAME = 'Chrome Extension';
