<script setup lang="ts">
import { ref } from 'vue'
import AppLayout from '@/Layouts/AppLayout.vue'
import AppButton from '@/Components/ui/AppButton.vue'

defineOptions({ layout: AppLayout })

// Card 7046. `name` is what the app calls itself; `host` is where approving sends people, which
// it can't make up.
const props = defineProps<{
    app: { name: string; host: string; local: boolean }
    /** false when the app only asked to read (card 7145). */
    canChange: boolean
    account: string
    authToken: string
    csrfToken: string
    action: string
}>()

const access = ref<'write' | 'read'>(props.canChange ? 'write' : 'read')
const choices = [
    { value: 'write', label: 'Read and change', hint: 'It can also add titles, and change their status, score, episodes and notes.' },
    { value: 'read', label: 'Read only', hint: "It can't change anything." },
]
</script>

<template>
    <Head title="Connect an app">
        <meta name="robots" content="noindex,nofollow" />
    </Head>
    <div class="max-w-md mx-auto mt-16 space-y-6">
        <h1 class="text-2xl font-bold wrap-anywhere">Connect {{ app.name }} to AniTrack?</h1>

        <p class="text-gray-300" data-test="connect-host">
            <template v-if="app.local">This is an app on this computer.</template>
            <template v-else>You'll go back to <strong class="wrap-anywhere">{{ app.host }}</strong>.</template>
            Only connect it if you just started this yourself.
        </p>

        <div class="space-y-3 text-gray-300">
            <p>It can read your whole list, with your private titles and notes.</p>
            <fieldset v-if="canChange" class="space-y-2" data-test="connect-access">
                <legend class="mb-2">What may it do?</legend>
                <label
                    v-for="choice in choices"
                    :key="choice.value"
                    class="flex items-start gap-3 rounded-lg border p-3 cursor-pointer"
                    :class="access === choice.value ? 'border-primary-500' : 'border-gray-700'"
                >
                    <input v-model="access" type="radio" name="access" :value="choice.value" class="mt-1 accent-primary-500" form="connect-form" />
                    <span>
                        <span class="block font-medium text-gray-100">{{ choice.label }}</span>
                        <span class="block text-sm text-gray-400">{{ choice.hint }}</span>
                    </span>
                </label>
            </fieldset>
            <p v-else>It can't change anything.</p>
            <p>It can't delete anything or see your password. You can disconnect it in Settings.</p>
        </div>

        <p class="text-sm text-gray-400">You're signed in as <strong class="break-all">{{ account }}</strong>.</p>

        <!-- Plain forms: the answer is a redirect to another site, which an Inertia visit can't follow. -->
        <div class="flex flex-wrap gap-3">
            <form id="connect-form" method="post" :action="action">
                <input type="hidden" name="_token" :value="csrfToken" />
                <input type="hidden" name="auth_token" :value="authToken" />
                <AppButton type="submit" label="Connect" />
            </form>
            <form method="post" :action="action">
                <input type="hidden" name="_token" :value="csrfToken" />
                <input type="hidden" name="_method" value="DELETE" />
                <input type="hidden" name="auth_token" :value="authToken" />
                <AppButton type="submit" label="Cancel" severity="secondary" />
            </form>
        </div>
    </div>
</template>
