import type { AuthenticatedUser } from '@/types/api';
import { DEVELOPMENT, defaultApiBaseUrl } from './config';
import { allowedServer } from './server';

interface StoredAuth {
    token: string;
    tokenId: number;
    user: AuthenticatedUser;
}

interface StoredSettings {
    apiBaseUrl: string;
}

const AUTH_KEY = 'auth';
const SETTINGS_KEY = 'settings';
const SIGN_IN_MESSAGE_KEY = 'signInMessage';

export async function getAuth(): Promise<StoredAuth | null> {
    const result = await chrome.storage.local.get(AUTH_KEY);
    return (result[AUTH_KEY] as StoredAuth | undefined) ?? null;
}

export async function setAuth(auth: StoredAuth): Promise<void> {
    await chrome.storage.local.set({ [AUTH_KEY]: auth });
}

export async function clearAuth(): Promise<void> {
    await chrome.storage.local.remove(AUTH_KEY);
}

export async function getSettings(): Promise<StoredSettings> {
    const result = await chrome.storage.local.get(SETTINGS_KEY);
    const stored = result[SETTINGS_KEY] as Partial<StoredSettings> | undefined;
    return {
        // Saved by an older version or a development build: not every address is used any more.
        apiBaseUrl: allowedServer(stored?.apiBaseUrl ?? '', DEVELOPMENT) ?? defaultApiBaseUrl(),
    };
}

export async function setApiBaseUrl(url: string): Promise<void> {
    const current = await getSettings();
    await chrome.storage.local.set({
        [SETTINGS_KEY]: { ...current, apiBaseUrl: url },
    });
}

/** How the last sign-in ended, for the popup that was closed meanwhile. Gone with the browser. */
export async function setSignInMessage(message: string | null): Promise<void> {
    await chrome.storage.session.set({ [SIGN_IN_MESSAGE_KEY]: message });
}

export async function takeSignInMessage(): Promise<string | null> {
    const result = await chrome.storage.session.get(SIGN_IN_MESSAGE_KEY);
    await chrome.storage.session.remove(SIGN_IN_MESSAGE_KEY);
    return (result[SIGN_IN_MESSAGE_KEY] as string | null | undefined) ?? null;
}

export type { StoredAuth, StoredSettings };
