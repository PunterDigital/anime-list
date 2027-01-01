<script setup lang="ts">
import { ref } from 'vue'
import { useForm } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'
import AppButton from '@/Components/ui/AppButton.vue'
import AppField from '@/Components/ui/AppField.vue'
import AppInputText from '@/Components/ui/AppInputText.vue'
import { useFormErrors } from '@/composables/useFormErrors'

defineOptions({ layout: AppLayout })

// `mailWorks` is false on a site whose mail was never set up (card 6669).
defineProps<{ mailWorks: boolean; expiresInMinutes: number }>()

const form = useForm({ email: '' })
const formEl = ref<HTMLFormElement | null>(null)
const { throttle, focusFirstError } = useFormErrors(form)

const sentTo = ref<string | null>(null)

function submit() {
    const email = form.email
    form.post(route('password.email'), {
        onSuccess: () => {
            sentTo.value = email
        },
        onError: () => focusFirstError(formEl.value),
    })
}
</script>

<template>
    <Head title="Forgot password">
        <meta name="robots" content="noindex,follow" />
    </Head>
    <div class="max-w-md mx-auto mt-16">
        <h1 class="text-2xl font-bold mb-6">Forgot your password?</h1>

        <p v-if="!mailWorks" class="text-gray-300" data-test="reset-unavailable">
            We can't send email at the moment, so we can't send you a link.
            <Link :href="route('contact')" class="text-primary-400 underline hover:text-primary-300">Write to us</Link>
            and we'll help you back in. If you have a passkey, you can still use it on the
            <Link :href="route('login')" class="text-primary-400 underline hover:text-primary-300">login page</Link>.
        </p>

        <div v-else-if="sentTo" role="status" class="space-y-4 text-gray-300">
            <p>
                If <strong class="break-all">{{ sentTo }}</strong> has an AniTrack account, an email with a link is on its way.
                The link works for {{ expiresInMinutes }} minutes.
            </p>
            <p>
                Nothing after a few minutes? Look in your spam folder. We send one link at a time, so you can ask for a new one
                when this one has ended. Wrong address?
                <button type="button" class="text-primary-400 hover:text-primary-300 cursor-pointer" @click="sentTo = null">Try another one</button>.
            </p>
        </div>

        <form v-else ref="formEl" class="space-y-4" @submit.prevent="submit">
            <p class="text-gray-400">Enter the email address of your account. We'll send you a link to choose a new password.</p>
            <AppField id="email" v-slot="{ field }" label="Email" :error="form.errors.email">
                <AppInputText v-bind="field" v-model="form.email" type="email" autocomplete="email" class="w-full" required autofocus />
            </AppField>
            <p v-if="throttle" role="alert" class="text-red-400 text-sm">{{ throttle }}</p>
            <AppButton type="submit" :loading="form.processing" class="w-full" label="Send the link" />
        </form>

        <p class="text-gray-400 text-sm mt-6 text-center">
            <Link :href="route('login')" class="text-primary-400 underline hover:text-primary-300">Back to login</Link>
        </p>
    </div>
</template>
