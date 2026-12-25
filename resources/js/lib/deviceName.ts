/**
 * "Chrome on Mac": a passkey's name when its owner gives none (card 6695). A second one made
 * in the same place gets a number.
 */
export function deviceName(userAgent: string, taken: string[] = []): string {
    const browser = [
        ['Edge', /Edg(e|A|iOS)?\//],
        ['Opera', /OPR\/|Opera/],
        ['Samsung Internet', /SamsungBrowser\//],
        ['Firefox', /Firefox\/|FxiOS\//],
        ['Chrome', /Chrome\/|CriOS\//],
        ['Safari', /Safari\//],
    ].find(([, pattern]) => (pattern as RegExp).test(userAgent))?.[0] as string | undefined

    // An iPad's Safari says it is a Mac, so it is called that.
    const device = [
        ['iPhone', /iPhone/],
        ['iPad', /iPad/],
        ['Android', /Android/],
        ['Windows', /Windows/],
        ['Mac', /Macintosh|Mac OS X/],
        ['Chromebook', /CrOS/],
        ['Linux', /Linux/],
    ].find(([, pattern]) => (pattern as RegExp).test(userAgent))?.[0] as string | undefined

    const name = browser && device ? `${browser} on ${device}` : browser ?? device ?? 'Passkey'

    let unique = name
    for (let n = 2; taken.includes(unique); n++) unique = `${name} (${n})`

    return unique
}
