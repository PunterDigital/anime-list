import { usePage } from '@inertiajs/vue3'
import { ref, onMounted, onUnmounted } from 'vue'

// Module-level singleton so all components share one timer
let refCount = 0
let intervalId: ReturnType<typeof setInterval> | null = null
const now = ref(Date.now())

/**
 * Times that count down, and dates in the visitor's own time zone. The server HTML and the
 * browser's first render have to say the same (card 6406): both use the server's clock
 * (`server_now`) and, for visitors without a time zone in their settings, UTC. Right after
 * mounting it switches to the browser's clock and time zone.
 */
export function useCountdown() {
    const serverNow = usePage<{ server_now?: number }>().props.server_now
    // On the server nothing mounts, so this is every render; there `now` would otherwise stay
    // at the time the server renderer started.
    if (refCount === 0) now.value = serverNow ?? Date.now()
    const mounted = ref(false)
    const zone = (timezone?: string) => timezone ?? (mounted.value ? undefined : 'UTC')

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

    function formatLocalTime(iso: string, timezone?: string): string {
        try {
            return new Date(iso).toLocaleTimeString('en-US', {
                hour: '2-digit',
                minute: '2-digit',
                timeZone: zone(timezone),
                hour12: true,
            })
        } catch {
            return new Date(iso).toLocaleTimeString('en-US', {
                hour: '2-digit',
                minute: '2-digit',
                hour12: true,
            })
        }
    }

    function formatLocalDate(iso: string, timezone?: string): string {
        try {
            return new Date(iso).toLocaleDateString('en-US', {
                weekday: 'short',
                month: 'short',
                day: 'numeric',
                timeZone: zone(timezone),
            })
        } catch {
            return new Date(iso).toLocaleDateString('en-US', {
                weekday: 'short',
                month: 'short',
                day: 'numeric',
            })
        }
    }

    return { now, formatCountdown, formatLocalTime, formatLocalDate }
}
