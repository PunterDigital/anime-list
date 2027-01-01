<script setup lang="ts">
import { useForm } from '@inertiajs/vue3'
import AppButton from '@/Components/ui/AppButton.vue'
import { useFormErrors } from '@/composables/useFormErrors'

// In Settings, card 7150: an address that is waiting for its link to be opened.
defineProps<{ email: string; newAddress: string | null }>()

const sendForm = useForm({})
const cancelForm = useForm({})
const { throttle } = useFormErrors(sendForm)
</script>

<template>
    <div class="text-sm text-amber-300 bg-amber-950/40 border border-amber-800 rounded-lg p-4 mb-4 space-y-4" data-test="email-proof">
        <p v-if="newAddress">
            Your email address changes to <strong class="break-all">{{ newAddress }}</strong> once you open the link we sent there.
            Until then it stays {{ email }}.
        </p>
        <p v-else>
            Confirm your email address: open the link we sent to <strong class="break-all">{{ email }}</strong>.
            Until then you can't add passkeys, API tokens, the Chrome extension or AI apps, and your scores don't count in AniTrack's ratings.
        </p>
        <p v-if="throttle" role="alert" class="text-red-400">{{ throttle }}</p>
        <div class="flex items-center gap-3">
            <AppButton
                type="button"
                size="small"
                label="Send a new link"
                :loading="sendForm.processing"
                @click="sendForm.post(route('verification.send'), { preserveScroll: true })"
            />
            <AppButton
                v-if="newAddress"
                type="button"
                size="small"
                severity="secondary"
                label="Keep my address"
                :loading="cancelForm.processing"
                @click="cancelForm.delete(route('settings.pending-email.destroy'), { preserveScroll: true })"
            />
        </div>
    </div>
</template>
