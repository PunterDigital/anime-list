/**
 * Words of a Markdown source that are missing after a trip through the rich
 * editor (card 7822). Markup may change on the way (escapes, list numbers,
 * padding in tables), the text may not. Counted as words too: a checkbox, and
 * the start of a hidden comment, which the editor would turn into visible text.
 * HTML tags don't count: the site leaves them out anyway.
 */
export function lostWords(source: string, result: string): string[] {
    const left = new Map<string, number>()
    for (const word of words(result)) left.set(word, (left.get(word) ?? 0) + 1)

    const lost: string[] = []
    for (const word of words(source)) {
        const count = left.get(word) ?? 0
        if (count > 0) left.set(word, count - 1)
        else lost.push(word)
    }
    return lost
}

function words(markdown: string): string[] {
    return (
        markdown
            .replace(/^\s*(?:>\s*)*\d+[.)]\s/gm, ' ')
            .replace(/&#?\w+;/g, ' ')
            .replace(/<\/?[a-z][a-z0-9-]*(?:\s[^>]*)?\/?>/gi, ' ')
            .match(/<!--|\[ \]|[\p{L}\p{N}]+/gu) ?? []
    )
}
