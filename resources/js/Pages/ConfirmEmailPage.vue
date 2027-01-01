<script setup lang="ts">
import { useForm } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'
import AppButton from '@/Components/ui/AppButton.vue'
import { useFormErrors } from '@/composables/useFormErrors'

defineOptions({ layout: AppLayout })

// Card 7150. The same page for a new account and for an address that has one: only the email tells them apart.
const props = defineProps<{ sentTo: string; signedIn: boolean; hours: number; redirect: string | null }>()

const loginQuery = props.redirect ? { redirect: props.redirect } : {}
const form = useForm({})
const { throttle } = useFormErrors(form)
</script>

<template>
    <Head title="Check your email">
        <meta name="robots" content="noindex,follow" />
    </Head>
    <div class="max-w-md mx-auto mt-16 space-y-4 text-gray-300">
        <h1 class="text-2xl font-bold mb-6 text-white">Check your email</h1>

        <template v-if="signedIn">
            <p>
                Confirm that <strong class="break-all">{{ sentTo }}</strong> is yours: open the link in the email we sent there.
                It works for {{ hours }} hours.
            </p>
            <p>
                You can keep your list in the meantime. Passkeys, API tokens, the Chrome extension and AI apps need a confirmed address.
                Wrong address? Change it in <Link :href="route('settings')" class="text-primary-400 underline hover:text-primary-300">Settings</Link>.
            </p>
            <form class="space-y-4" @submit.prevent="form.post(route('verification.send'))">
                <p v-if="throttle" role="alert" class="text-red-400 text-sm">{{ throttle }}</p>
                <AppButton type="submit" :loading="form.processing" class="w-full" label="Send a new link" />
            </form>
        </template>

        <template v-else>
            <p>
                We sent an email to <strong class="break-all">{{ sentTo }}</strong>. Open the link in it to confirm that the address is yours.
                It works for {{ hours }} hours.
            </p>
            <p>You can sign in and start your list right away. Nothing after a few minutes? Look in your spam folder, or sign in to get a new link.</p>
            <p class="text-sm mt-6 text-center">
                <Link :href="route('login', loginQuery)" class="text-primary-400 underline hover:text-primary-300">Go to login</Link>
            </p>
        </template>
    </div>
</template>
