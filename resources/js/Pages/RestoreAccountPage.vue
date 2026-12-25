<script setup lang="ts">
import { useForm } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'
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
            <button
                type="button"
                :disabled="form.processing"
                class="bg-primary-600 hover:bg-primary-700 text-white px-4 py-2 rounded-lg transition disabled:opacity-50"
                @click="form.post(route('account.restore.store'))"
            >
                Bring my account back
            </button>
            <Link :href="route('home')" class="border border-gray-700 hover:bg-gray-900 text-gray-100 px-4 py-2 rounded-lg transition">
                Leave it closed
            </Link>
        </div>
    </div>
</template>
