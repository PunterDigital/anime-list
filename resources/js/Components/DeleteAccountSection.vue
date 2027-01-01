<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from 'vue'
import { useForm } from '@inertiajs/vue3'
import { Passkeys, UserCancelledError } from '@laravel/passkeys'
import AppButton from '@/Components/ui/AppButton.vue'
import AppField from '@/Components/ui/AppField.vue'
import AppPassword from '@/Components/ui/AppPassword.vue'
import { useFormErrors } from '@/composables/useFormErrors'

// Card 6697. The 14 days are AccountDeletionService::GRACE_DAYS.
defineProps<{ isAdmin: boolean; hasPasskeys: boolean }>()

const open = ref(false)
const form = useForm({ password: '' })
const formEl = ref<HTMLFormElement | null>(null)
const { throttle, focusFirstError } = useFormErrors(form)

const passkeySupported = ref(false)
const passkeyBusy = ref(false)
const passkeyError = ref<string | null>(null)

onMounted(() => {
    passkeySupported.value = Passkeys.isSupported()
})
onBeforeUnmount(() => Passkeys.cancel())

function cancel() {
    Passkeys.cancel()
    open.value = false
    passkeyError.value = null
    form.reset()
    form.clearErrors()
}

function closeWithPassword() {
    passkeyError.value = null
    form.post(route('settings.account.close'), {
        preserveScroll: true,
        onError: () => focusFirstError(formEl.value),
    })
}

async function closeWithPasskey() {
    passkeyError.value = null
    passkeyBusy.value = true

    try {
        const { redirect } = await Passkeys.verify({
            routes: {
                options: route('settings.account.passkey-options'),
                submit: route('settings.account.close-with-passkey'),
            },
        })
        window.location.href = typeof redirect === 'string' ? redirect : route('login')
    } catch (e) {
        if (!(e instanceof UserCancelledError)) {
            passkeyError.value = e instanceof Error ? e.message : "Couldn't check the passkey."
        }
    } finally {
        passkeyBusy.value = false
    }
}
</script>

<template>
    <section class="bg-gray-900 border border-red-900/60 rounded-xl p-6" aria-labelledby="delete-account">
        <h2 id="delete-account" class="text-lg font-semibold mb-1">Delete account</h2>

        <p v-if="isAdmin" class="text-sm text-gray-400">
            This account is an admin. Another admin has to take that away before it can be deleted.
        </p>

        <template v-else>
            <p class="text-sm text-gray-300">
                Your account closes at once. For 14 days you can sign in to bring everything back; after that it is erased for good.
            </p>
            <AppButton v-if="!open" class="mt-4" label="Delete my account…" severity="danger" outlined @click="open = true" />

            <div v-else class="mt-4 space-y-4 text-sm text-gray-300">
                <div>
                    <p class="font-medium text-gray-100">What happens now</p>
                    <ul class="mt-1 list-disc space-y-1 pl-5">
                        <li>You are signed out everywhere, and your API tokens, the Chrome extension and connected AI apps stop working. You set those up again if you come back.</li>
                        <li>Your profile, list and playlists are no longer on the site, and your scores no longer count.</li>
                    </ul>
                </div>
                <div>
                    <p class="font-medium text-gray-100">What is erased after 14 days</p>
                    <ul class="mt-1 list-disc space-y-1 pl-5">
                        <li>Your account and profile. Your username and email address can then be used again.</li>
                        <li>Your list, with every score, date and note.</li>
                        <li>Your playlists, passkeys and recommendations.</li>
                    </ul>
                    <p class="mt-2">Messages you sent through the contact form stay with us, without a link to the account.</p>
                </div>
                <p>
                    Want to keep your list?
                    <a :href="route('list.export')" class="text-primary-400 underline hover:text-primary-300">Export it first</a>
                    as a MyAnimeList file.
                </p>

                <form ref="formEl" class="space-y-4" @submit.prevent="closeWithPassword">
                    <AppField id="delete-account-password" v-slot="{ field }" label="Your password" :error="form.errors.password">
                        <AppPassword
                            v-bind="field"
                            v-model="form.password"
                            toggle-mask
                            autocomplete="current-password"
                            class="w-full"
                            input-class="w-full"
                            required
                        />
                    </AppField>
                    <p v-if="throttle || passkeyError" role="alert" class="text-red-400">{{ throttle ?? passkeyError }}</p>
                    <div class="flex flex-wrap gap-2">
                        <AppButton type="submit" label="Delete my account" severity="danger" :loading="form.processing" :disabled="passkeyBusy" />
                        <AppButton
                            v-if="hasPasskeys && passkeySupported"
                            :label="passkeyBusy ? 'Waiting for passkey…' : 'Delete with a passkey instead'"
                            severity="danger"
                            outlined
                            :loading="passkeyBusy"
                            :disabled="form.processing"
                            @click="closeWithPasskey"
                        />
                        <AppButton label="Keep my account" severity="secondary" text @click="cancel" />
                    </div>
                </form>
            </div>
        </template>
    </section>
</template>
