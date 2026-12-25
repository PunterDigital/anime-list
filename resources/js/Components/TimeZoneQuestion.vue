<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { router, usePage } from '@inertiajs/vue3'
import AppButton from '@/Components/ui/AppButton.vue'
import { useCountdown } from '@/composables/useCountdown'
import { useToast } from '@/composables/useToast'
import { http } from '@/lib/http'
import { browserZone, isPlace, zoneLabel } from '@/lib/timeZones'
import type { User } from '@/types'

/**
 * Accounts used to start on UTC without a word (card 6664). Someone who never picked a zone and
 * whose browser is somewhere else gets this question once; nothing changes without a yes.
 */
const page = usePage<{ auth: { user: User | null } }>()
const toast = useToast()
const { now } = useCountdown()

// Only the browser knows its zone, so the server HTML never has the question.
const zone = ref('UTC')
onMounted(() => { zone.value = browserZone() })

const label = computed(() => zoneLabel(zone.value, now.value))
const isAsking = computed(() => isPlace(zone.value) && !!page.props.auth.user?.timezone_is_default)
const saving = ref<string | null>(null)

async function answer(timezone: string) {
    if (saving.value) return
    saving.value = timezone
    try {
        await http.patch(route('settings.timezone'), { timezone })
        toast.add({
            severity: 'success',
            summary: timezone === 'UTC' ? 'Times stay in UTC' : `Times are now in ${label.value}`,
            detail: 'You can change this in Settings.',
            life: 5000,
        })
        // The week starts at another hour now, so the shows come again as well.
        router.reload()
    } catch {
        toast.add({ severity: 'error', summary: "Couldn't save your time zone", detail: 'Try again.', life: 6000 })
    } finally {
        saving.value = null
    }
}
</script>

<template>
    <section
        v-if="isAsking"
        aria-label="Time zone"
        class="flex flex-col gap-3 rounded-lg border border-gray-700 bg-gray-900 p-4 sm:flex-row sm:items-center sm:justify-between"
    >
        <p class="text-sm text-gray-200">
            Show times in {{ label }}? Your account is set to UTC.
        </p>
        <div class="flex shrink-0 flex-wrap gap-2">
            <AppButton size="small" label="Yes, use my time" :loading="saving === zone" @click="answer(zone)" />
            <AppButton size="small" severity="secondary" label="Keep UTC" :loading="saving === 'UTC'" @click="answer('UTC')" />
        </div>
    </section>
</template>
