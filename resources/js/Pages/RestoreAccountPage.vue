<script setup lang="ts">
import { useForm } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'
import AppButton from '@/Components/ui/AppButton.vue'
import { useFormErrors } from '@/composables/useFormErrors'

defineOptions({ layout: AppLayout })

// The right password or passkey, for a closed account: its owner can bring it back (card 6697), or
// only download their data if an admin deleted it (card 6933).
defineProps<{ name: string; erased_on: string; can_restore: boolean }>()

const form = useForm({})
const { throttle } = useFormErrors(form)
</script>

<template>
    <Head :title="can_restore ? 'Bring your account back?' : 'Your account is being deleted'">
        <meta name="robots" content="noindex,nofollow" />
    </Head>
    <div v-if="!can_restore" class="max-w-md mx-auto mt-16 space-y-6">
        <h1 class="text-2xl font-bold">Your account is being deleted</h1>
        <p class="text-gray-300">
            Hi {{ name }}. We closed this account, and it can't be opened again. Everything in it is erased on
            <strong>{{ erased_on }}</strong>.
        </p>
        <p class="text-gray-300">
            Until then you can download your data: your profile, your list with every score, date and note, and your playlists.
        </p>
        <!-- A plain link: Inertia can't receive a file. -->
        <AppButton :href="route('account.download')" external label="Download my data" />
    </div>
    <div v-else class="max-w-md mx-auto mt-16 space-y-6">
        <h1 class="text-2xl font-bold">Bring your account back?</h1>
        <p class="text-gray-300">
            Hi {{ name }}. You closed this account. Everything in it is still here, and is erased on
            <strong>{{ erased_on }}</strong>.
        </p>
        <p class="text-gray-300">
            Bringing it back restores your list, scores, notes, playlists and passkeys. If your list was public, it is public again. API tokens, the Chrome extension and connected AI apps have to be set up again.
        </p>
        <p v-if="throttle" role="alert" class="text-red-400 text-sm">{{ throttle }}</p>
        <div class="flex flex-wrap gap-3">
            <AppButton :loading="form.processing" @click="form.post(route('account.restore.store'))">Bring my account back</AppButton>
            <AppButton :href="route('home')" severity="secondary" outlined label="Leave it closed" />
        </div>
    </div>
</template>
