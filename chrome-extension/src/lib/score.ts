export const SCORE_ERROR = 'Use a whole number from 0 to 10.';

/**
 * What the score field sends. List scores are whole numbers from 0 to 10, sent
 * as typed; 0 and an empty field (null) both mean "no score". Returns undefined
 * for anything the API would refuse.
 */
export function parseScore(raw: string | number): number | null | undefined {
    const text = String(raw).trim();
    if (text === '') return null;

    const score = Number(text);
    return Number.isInteger(score) && score >= 0 && score <= 10 ? score : undefined;
}
