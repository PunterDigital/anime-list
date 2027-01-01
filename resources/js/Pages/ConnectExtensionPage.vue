<script setup lang="ts">
import AppLayout from '@/Layouts/AppLayout.vue'
import AppButton from '@/Components/ui/AppButton.vue'

defineOptions({ layout: AppLayout })

// Card 7098. Opened by the Chrome extension, in a window of its own.
defineProps<{
    account: string
    asked: { redirect_uri: string; code_challenge: string; state: string }
    csrfToken: string
    action: string
    cancelUrl: string
}>()
</script>

<template>
    <Head title="Connect the extension">
        <meta name="robots" content="noindex,nofollow" />
    </Head>
    <div class="max-w-md mx-auto mt-10 space-y-6">
        <h1 class="text-2xl font-bold">Connect the AniTrack extension to your account?</h1>

        <p class="text-gray-300">Only connect it if you just pressed "Sign in with AniTrack" in the extension.</p>

        <div class="space-y-2 text-gray-300">
            <p>It can:</p>
            <ul class="list-disc pl-6 space-y-1">
                <li>read your whole list, with your private titles and notes</li>
                <li>add titles, change them and remove them from your list</li>
            </ul>
            <p>It never sees your password. You can end this in Settings, under API Tokens.</p>
        </div>

        <p class="text-sm text-gray-400">You're signed in as <strong class="break-all">{{ account }}</strong>.</p>

        <!-- Plain forms: both answers are addresses that Chrome hands to the extension. -->
        <div class="flex flex-wrap gap-3">
            <form method="post" :action="action">
                <input type="hidden" name="_token" :value="csrfToken" />
                <input v-for="(value, name) in asked" :key="name" type="hidden" :name="name" :value="value" />
                <AppButton type="submit" label="Approve" />
            </form>
            <AppButton external :href="cancelUrl" label="Cancel" severity="secondary" />
        </div>
    </div>
</template>
