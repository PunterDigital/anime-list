import type { ListStatus } from '@/types'
import { useFeature } from '@/composables/useFeature'

/**
 * Card 6603: "Ready to Watch" is behind the `ready-to-watch` flag. Returns a
 * filter that leaves it out of a list of statuses while the flag is off, unless
 * `inUse` says an entry already has it (the server allows the same).
 */
export function useListStatuses() {
    const enabled = useFeature('ready-to-watch')

    return function available<T extends string>(statuses: readonly T[], inUse = false): T[] {
        const hidden: ListStatus = 'ready_to_watch'
        return statuses.filter(s => s !== hidden || enabled.value || inUse)
    }
}
