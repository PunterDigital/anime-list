<script setup lang="ts">
import { ref } from 'vue'
import { router } from '@inertiajs/vue3'
import AppButton from '@/Components/ui/AppButton.vue'

// Card 7046.
interface ConnectedApp {
    id: string
    name: string
    host: string
    read_only: boolean
    last_used_at: string | null
}

const props = defineProps<{ url: string; apps: ConnectedApp[]; formatWhen: (iso: string | null) => string }>()

const copied = ref(false)
const disconnecting = ref<string | null>(null)

async function copy() {
    try {
        await navigator.clipboard.writeText(props.url)
        copied.value = true
        setTimeout(() => (copied.value = false), 2000)
    } catch {
        // The address is on the page to select.
    }
}

function disconnect(app: ConnectedApp) {
    if (!window.confirm(`Disconnect ${app.name}? It can't use your list any more.`)) return

    router.delete(route('settings.connected-apps.destroy', app.id), {
        preserveScroll: true,
        onStart: () => (disconnecting.value = app.id),
        onFinish: () => (disconnecting.value = null),
    })
}
</script>

<template>
    <section class="bg-gray-900 border border-gray-800 rounded-xl p-6" data-test="connected-apps">
        <h2 class="text-lg font-semibold mb-1">AI apps</h2>
        <p class="text-sm text-gray-400 mb-4">
            Ask Claude or ChatGPT about your list, or tell it what you watched. Add this address there as a
            connector, and approve it on the page that opens. There you can also make it read-only. It can't delete anything.
        </p>

        <div class="flex items-center gap-2 mb-6">
            <code class="min-w-0 flex-1 break-all bg-gray-950 border border-gray-800 rounded px-3 py-2 text-sm font-mono" data-test="mcp-url">{{ url }}</code>
            <span role="status" class="sr-only">{{ copied ? 'Address copied' : '' }}</span>
            <AppButton type="button" size="small" :label="copied ? 'Copied' : 'Copy'" severity="secondary" @click="copy" />
        </div>

        <p v-if="apps.length === 0" class="text-sm text-gray-400">No apps connected.</p>

        <ul v-else class="divide-y divide-gray-800">
            <li v-for="app in apps" :key="app.id" class="py-3 flex items-start justify-between gap-3">
                <div class="min-w-0 flex-1">
                    <span class="font-medium wrap-anywhere">{{ app.name }}</span>
                    <div class="text-xs text-gray-400 mt-1">{{ app.host }} · {{ app.read_only ? 'Read only' : 'Can change your list' }} · Last used: {{ formatWhen(app.last_used_at) }}</div>
                </div>
                <AppButton
                    type="button"
                    size="small"
                    label="Disconnect"
                    :aria-label="`Disconnect ${app.name}`"
                    severity="danger"
                    outlined
                    :loading="disconnecting === app.id"
                    :disabled="disconnecting === app.id"
                    @click="disconnect(app)"
                />
            </li>
        </ul>
    </section>
</template>
