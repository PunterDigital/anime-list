import { usePage } from '@inertiajs/vue3'
import { computed, ref, onMounted, onUnmounted } from 'vue'
import { browserZone, knownZone } from '@/lib/timeZones'

// Module-level singleton so all components share one timer
let refCount = 0
let intervalId: ReturnType<typeof setInterval> | null = null
const now = ref(Date.now())

/**
 * Times that count down, and dates in the visitor's own time zone. The server HTML and the
 * browser's first render have to say the same (card 6406): both use the server's clock
 * (`server_now`) and, for guests, UTC. Right after mounting it switches to the browser's clock
 * and time zone. Someone who is signed in always sees the zone from their settings.
 */
export function useCountdown() {
    const page = usePage<{ server_now?: number; auth?: { user: { timezone?: string } | null } }>()
    const serverNow = page.props.server_now
    // On the server nothing mounts, so this is every render; there `now` would otherwise stay
    // at the time the server renderer started.
    if (refCount === 0) now.value = serverNow ?? Date.now()
    const mounted = ref(false)
    const timeZone = computed(() => {
        const account = page.props.auth?.user?.timezone
        if (account) return knownZone(account)
        return mounted.value ? browserZone() : 'UTC'
    })

    onMounted(() => {
        mounted.value = true
        refCount++
        if (refCount === 1) {
            now.value = Date.now()
            intervalId = setInterval(() => {
                now.value = Date.now()
            }, 60_000)
        }
    })

    onUnmounted(() => {
        refCount--
        if (refCount === 0 && intervalId !== null) {
            clearInterval(intervalId)
            intervalId = null
        }
    })

    function formatCountdown(airsAt: string): string {
        const target = new Date(airsAt).getTime()
        if (Number.isNaN(target)) return '--'
        const seconds = Math.floor((target - now.value) / 1000)
        if (seconds <= 0) return 'Aired'
        const d = Math.floor(seconds / 86400)
        const h = Math.floor((seconds % 86400) / 3600)
        const m = Math.floor((seconds % 3600) / 60)
        if (d > 0) return `${d}d ${h}h`
        if (h > 0) return `${h}h ${m}m`
        return `${m}m`
    }

    function formatLocalTime(iso: string): string {
        return new Date(iso).toLocaleTimeString('en-US', {
            hour: '2-digit',
            minute: '2-digit',
            timeZone: timeZone.value,
            hour12: true,
        })
    }

    function formatLocalDate(iso: string): string {
        return new Date(iso).toLocaleDateString('en-US', {
            weekday: 'short',
            month: 'short',
            day: 'numeric',
            timeZone: timeZone.value,
        })
    }

    /** "Oct 6, 2023", for days that are past (card 6691). */
    function formatPastDate(iso: string): string {
        return new Date(iso).toLocaleDateString('en-US', {
            month: 'short',
            day: 'numeric',
            year: 'numeric',
            timeZone: timeZone.value,
        })
    }

    return { now, timeZone, formatPastDate, formatCountdown, formatLocalTime, formatLocalDate }
}
