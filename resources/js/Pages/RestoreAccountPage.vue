<script setup lang="ts">
import { useForm } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'
import AppButton from '@/Components/ui/AppButton.vue'
import { useFormErrors } from '@/composables/useFormErrors'

defineOptions({ layout: AppLayout })

// Card 6697: the right password or passkey, for an account its owner closed.
defineProps<{ name: string; erased_on: string }>()

const form = useForm({})
const { throttle } = useFormErrors(form)
</script>

<template>
    <Head title="Bring your account back?">
        <meta name="robots" content="noindex,nofollow" />
    </Head>
    <div class="max-w-md mx-auto mt-16 space-y-6">
        <h1 class="text-2xl font-bold">Bring your account back?</h1>
        <p class="text-gray-300">
            Hi {{ name }}. You closed this account. Everything in it is still here, and is erased on
            <strong>{{ erased_on }}</strong>.
        </p>
        <p class="text-gray-300">
            Bringing it back restores your list, scores, notes, playlists, passkeys and API tokens. If your list was public, it is public again.
        </p>
        <p v-if="throttle" role="alert" class="text-red-400 text-sm">{{ throttle }}</p>
        <div class="flex flex-wrap gap-3">
            <AppButton :loading="form.processing" @click="form.post(route('account.restore.store'))">Bring my account back</AppButton>
            <AppButton :href="route('home')" severity="secondary" outlined label="Leave it closed" />
        </div>
    </div>
</template>
