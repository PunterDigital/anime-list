import { computed, ref } from 'vue'
import { router, usePage } from '@inertiajs/vue3'
import { http } from '@/lib/http'
import { useToast } from '@/composables/useToast'
import type { User } from '@/types'

/**
 * The "public list" switch on My List and in Settings (card 6662). It saves by itself, and
 * `savedPublic` is what the server has: anything that depends on the list being open to
 * everyone (the Share button) follows that, not the switch.
 */
export function useListVisibility() {
    const page = usePage<{ auth: { user: User | null } }>()
    const toast = useToast()

    const savedPublic = computed(() => page.props.auth.user?.list_is_public ?? false)
    const isPublic = ref(savedPublic.value)
    const saving = ref(false)

    // One request at a time, so a quick on-off-on can't be stored in another order.
    async function save() {
        if (saving.value) return
        saving.value = true
        let saved = savedPublic.value
        try {
            while (isPublic.value !== saved) {
                const { data } = await http.patch<{ list_is_public: boolean }>(
                    route('settings.list-visibility'),
                    { list_is_public: isPublic.value },
                )
                saved = data.list_is_public
                router.replaceProp('auth.user.list_is_public', saved)
            }
        } catch {
            isPublic.value = saved
            toast.add({
                severity: 'error',
                summary: "Couldn't save",
                detail: `Your list is still ${saved ? 'public' : 'private'}. Try again.`,
                life: 6000,
            })
        } finally {
            saving.value = false
        }
    }

    return { isPublic, savedPublic, saving, save }
}
