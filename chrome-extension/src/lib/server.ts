export const LIVE_SERVER = 'https://anitrack.app';

/**
 * The server the extension talks to, as an origin, or null when it may not be used. Everything
 * goes over https; only a development build may also use plain http, to your own machine.
 */
export function allowedServer(address: string, development: boolean): string | null {
    if (!development) return address === LIVE_SERVER ? LIVE_SERVER : null;

    let url: URL;
    try {
        url = new URL(address);
    } catch {
        return null;
    }
    if (url.username || url.password) return null;
    const ownMachine = url.hostname === 'localhost' || url.hostname === '127.0.0.1';
    return url.protocol === 'https:' || (url.protocol === 'http:' && ownMachine) ? url.origin : null;
}
