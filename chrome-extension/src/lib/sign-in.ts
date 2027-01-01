// Signing in through the site (card 7098): the extension opens AniTrack's own page, the person
// approves there, and a one-time code comes back. Only this browser can use the code, because
// only it has the verifier behind the challenge (PKCE).

const base64url = (bytes: Uint8Array): string =>
    btoa(String.fromCharCode(...bytes)).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');

export function randomText(): string {
    return base64url(crypto.getRandomValues(new Uint8Array(32)));
}

export async function challengeFor(verifier: string): Promise<string> {
    return base64url(new Uint8Array(await crypto.subtle.digest('SHA-256', new TextEncoder().encode(verifier))));
}

export function connectUrl(apiBaseUrl: string, redirectUri: string, challenge: string, state: string): string {
    return `${apiBaseUrl}/extension/connect?${new URLSearchParams({ redirect_uri: redirectUri, code_challenge: challenge, state })}`;
}

/** The code in the address the site sent us back to, or null after Cancel. */
export function codeFrom(answer: string | undefined, state: string): string | null {
    const query = new URL(answer ?? '').searchParams;
    if (query.get('state') !== state) throw new Error('The answer belongs to another sign-in.');
    return query.get('code');
}
