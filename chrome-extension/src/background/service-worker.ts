// Signing in (card 7098) runs here and not in the popup: Chrome closes the popup as soon as the
// sign-in window opens. What went wrong is kept for the popup, which shows it when it opens again.
import { ApiClientError, exchangeCode } from '@/lib/api';
import { challengeFor, codeFrom, connectUrl, randomText } from '@/lib/sign-in';
import { getSettings, setSignInMessage } from '@/lib/storage';

const CANCELLED = 'You were not signed in. Press the button to try again.';

let running: Promise<string | null> | null = null;

/** @returns what to tell the person, or null when they are signed in */
async function signIn(): Promise<string | null> {
    const verifier = randomText();
    const state = randomText();
    const redirectUri = chrome.identity.getRedirectURL();
    const { apiBaseUrl } = await getSettings();
    const url = connectUrl(apiBaseUrl, redirectUri, await challengeFor(verifier), state);

    let answer: string | undefined;
    try {
        answer = await chrome.identity.launchWebAuthFlow({ url, interactive: true });
    } catch (err) {
        // Chrome tells a closed window from a page that didn't load only in the text.
        return /could not be loaded/i.test(String(err)) ? 'Could not reach AniTrack. Check your connection and try again.' : CANCELLED;
    }

    try {
        const code = codeFrom(answer, state);
        if (code === null) return CANCELLED;
        await exchangeCode(code, verifier, redirectUri);
        return null;
    } catch (err) {
        return err instanceof ApiClientError ? err.message : 'Something went wrong. Please try again.';
    }
}

async function signInAndTell(): Promise<string | null> {
    await setSignInMessage(null);
    const message = await signIn();
    await setSignInMessage(message);
    // Shows the result right away. Older versions of Chrome can't: then the next click on the icon does.
    await chrome.action.openPopup?.().catch(() => undefined);
    return message;
}

chrome.runtime.onMessage.addListener((message: { type?: string }, _sender, sendResponse) => {
    if (message?.type !== 'sign-in') return;

    running ??= signInAndTell().finally(() => {
        running = null;
    });
    running.then(sendResponse, () => sendResponse('Something went wrong. Please try again.'));
    return true; // the answer comes later
});

export {};
