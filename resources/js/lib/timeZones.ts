/**
 * Time zone names and local dates (cards 6663 and 6664). A local date is "YYYY-MM-DD"; counting
 * days on it happens in UTC, so a change to or from summer time can't skip or repeat one.
 */

// Chrome still gives some zones their old name, which PHP on the server may not know.
const RENAMED: Record<string, string> = {
    'Africa/Asmera': 'Africa/Asmara',
    'America/Buenos_Aires': 'America/Argentina/Buenos_Aires',
    'America/Catamarca': 'America/Argentina/Catamarca',
    'America/Coral_Harbour': 'America/Atikokan',
    'America/Cordoba': 'America/Argentina/Cordoba',
    'America/Godthab': 'America/Nuuk',
    'America/Indianapolis': 'America/Indiana/Indianapolis',
    'America/Jujuy': 'America/Argentina/Jujuy',
    'America/Louisville': 'America/Kentucky/Louisville',
    'America/Mendoza': 'America/Argentina/Mendoza',
    'Asia/Calcutta': 'Asia/Kolkata',
    'Asia/Katmandu': 'Asia/Kathmandu',
    'Asia/Rangoon': 'Asia/Yangon',
    'Asia/Saigon': 'Asia/Ho_Chi_Minh',
    'Atlantic/Faeroe': 'Atlantic/Faroe',
    'Europe/Kiev': 'Europe/Kyiv',
    'Pacific/Enderbury': 'Pacific/Kanton',
    'Pacific/Ponape': 'Pacific/Pohnpei',
    'Pacific/Truk': 'Pacific/Chuuk',
}

/** The browser's own zone, or UTC when it won't say. */
export function browserZone(): string {
    const zone = Intl.DateTimeFormat().resolvedOptions().timeZone || 'UTC'
    return /^(Etc\/)?(UTC|GMT|UCT|Zulu|Universal|Greenwich)$/.test(zone) ? 'UTC' : (RENAMED[zone] ?? zone)
}

/** Whether an account can be set to `zone`: the Settings list has places, not "Etc/GMT+5" or "EST5EDT". */
export function isPlace(zone: string): boolean {
    return /^(Africa|America|Antarctica|Arctic|Asia|Atlantic|Australia|Europe|Indian|Pacific)\//.test(zone)
}

/** `zone`, or UTC when this browser doesn't know it. */
export function knownZone(zone: string): string {
    try {
        new Intl.DateTimeFormat('en-US', { timeZone: zone })
        return zone
    } catch {
        return 'UTC'
    }
}

/** "Los Angeles (GMT-8)", or "UTC". The offset is the one at `at`. */
export function zoneLabel(zone: string, at: number): string {
    if (zone === 'UTC') return 'UTC'
    const offset = new Intl.DateTimeFormat('en-US', { timeZone: zone, timeZoneName: 'shortOffset' })
        .formatToParts(at)
        .find((part) => part.type === 'timeZoneName')!.value.replace('+0', '')
    // Etc/GMT+5 means five hours *behind*: only the offset is clear.
    if (zone.startsWith('Etc/') || !zone.includes('/')) return offset
    return `${zone.split('/').pop()!.replace(/_/g, ' ')} (${offset})`
}

/** Turns a moment into its local date in `zone`. */
export function localDateIn(zone: string): (at: number | string) => string {
    const format = new Intl.DateTimeFormat('en-US', { timeZone: zone, year: 'numeric', month: '2-digit', day: '2-digit' })
    return (at) => {
        const parts = Object.fromEntries(format.formatToParts(new Date(at)).map((part) => [part.type, part.value]))
        return `${parts.year}-${parts.month}-${parts.day}`
    }
}

export function addDays(date: string, days: number): string {
    const d = new Date(`${date}T00:00:00Z`)
    d.setUTCDate(d.getUTCDate() + days)
    return d.toISOString().slice(0, 10)
}

export function mondayOf(date: string): string {
    return addDays(date, -((new Date(`${date}T00:00:00Z`).getUTCDay() + 6) % 7))
}
