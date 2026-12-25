<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from 'vue'
import { useForm, usePage } from '@inertiajs/vue3'
import { Passkeys, ServerError, type VerifyResponse } from '@laravel/passkeys'
import AppLayout from '@/Layouts/AppLayout.vue'
import AppField from '@/Components/ui/AppField.vue'
import AppInputText from '@/Components/ui/AppInputText.vue'
import AppPassword from '@/Components/ui/AppPassword.vue'
import { useFormErrors } from '@/composables/useFormErrors'

defineOptions({ layout: AppLayout })

// A same-site path to come back to after signing in (e.g. the anime page whose
// "Sign in" link brought the guest here). The server only passes safe paths.
const props = defineProps<{ redirect?: string | null }>()

const redirectQuery = props.redirect ? { redirect: props.redirect } : {}

const form = useForm({
    email: '',
    password: '',
    remember: false,
    redirect: props.redirect ?? null,
})

const formEl = ref<HTMLFormElement | null>(null)
const { throttle, focusFirstError } = useFormErrors(form)

// "Your password is changed" after a reset. It stays, where the toast goes away.
const page = usePage<{ flash: { message?: string | null } }>()

const passkeySupported = ref(false)
const passkeyError = ref<string | null>(null)
const passkeyBusy = ref(false)

onMounted(() => {
    passkeySupported.value = Passkeys.isSupported()
    void offerPasskeys()
})

let left = false
onBeforeUnmount(() => {
    left = true
    Passkeys.cancel()
})

const passkeyOptions = () => ({
    remember: () => form.remember,
    routes: {
        options: route('passkeys.login.options'),
        submit: route('passkeys.login', redirectQuery),
    },
})

function finishPasskey({ redirect }: VerifyResponse) {
    window.location.href = typeof redirect === 'string' ? redirect : route('home')
}

// Saved passkeys among the email field's suggestions (card 6695). A browser that can't do
// that never asks the server, and nothing here is worth a message unless someone picked one.
async function offerPasskeys() {
    try {
        const verified = await Passkeys.autofill(passkeyOptions())
        if (verified) finishPasskey(verified)
    } catch (e) {
        if (!left && e instanceof ServerError && e.status === 422) passkeyError.value = e.message
    }
}

function submit() {
    form.post(route('login'), { onError: () => focusFirstError(formEl.value) })
}

async function signInWithPasskey() {
    passkeyError.value = null
    passkeyBusy.value = true

    try {
        finishPasskey(await Passkeys.verify(passkeyOptions()))
    } catch (e) {
        passkeyError.value = e instanceof Error ? e.message : "Couldn't sign in with a passkey."
    } finally {
        passkeyBusy.value = false
    }
}
</script>

<template>
    <Head title="Login" />
    <div class="max-w-md mx-auto mt-16">
        <h1 class="text-2xl font-bold mb-6">Login</h1>
        <p
            v-if="page.props.flash.message"
            class="bg-green-900/50 border border-green-700 text-green-300 px-4 py-3 rounded-lg mb-6"
        >
            {{ page.props.flash.message }}
        </p>
        <form ref="formEl" class="space-y-4" @submit.prevent="submit">
            <AppField id="email" v-slot="{ field }" label="Email" :error="form.errors.email">
                <AppInputText
                    v-bind="field"
                    v-model="form.email"
                    type="email"
                    autocomplete="email webauthn"
                    class="w-full"
                    required
                    autofocus
                />
            </AppField>
            <AppField id="password" v-slot="{ field }" label="Password" :error="form.errors.password">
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
            <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 text-sm">
                <label class="flex items-center gap-2 py-1 text-gray-300 cursor-pointer">
                    <input v-model="form.remember" type="checkbox" class="size-4 accent-primary-500" />
                    Keep me signed in
                </label>
                <Link :href="route('password.request')" class="py-1 text-primary-400 hover:text-primary-300">Forgot password?</Link>
            </div>
            <p v-if="throttle" role="alert" class="text-red-400 text-sm">{{ throttle }}</p>
            <button
                type="submit"
                :disabled="form.processing"
                class="w-full bg-primary-600 hover:bg-primary-700 text-white py-2 rounded-lg transition disabled:opacity-50"
            >
                Login
            </button>
        </form>

        <template v-if="passkeySupported">
            <div class="flex items-center gap-3 my-6">
                <span class="flex-1 h-px bg-gray-800" />
                <span class="text-xs text-gray-500 uppercase tracking-wider">or</span>
                <span class="flex-1 h-px bg-gray-800" />
            </div>
            <button
                type="button"
                :disabled="passkeyBusy"
                class="w-full flex items-center justify-center gap-2 border border-gray-700 hover:bg-gray-900 text-gray-100 py-2 rounded-lg transition disabled:opacity-50"
                @click="signInWithPasskey"
            >
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" class="w-5 h-5">
                    <path d="M15 7a4 4 0 1 1-8 0 4 4 0 0 1 8 0Z" />
                    <path d="m13 11 8 8-2 2-1-1-1 1-1-1-1 1-1-1-1 1-2-2v-3l2-5Z" />
                </svg>
                <span v-if="passkeyBusy">Waiting for passkey…</span>
                <span v-else>Sign in with a passkey</span>
            </button>
            <p v-if="passkeyError" class="text-red-400 text-sm mt-2 text-center">{{ passkeyError }}</p>
        </template>

        <p class="text-gray-500 text-sm mt-6 text-center">
            Don't have an account? <Link :href="route('register', redirectQuery)" class="text-primary-400 hover:text-primary-300">Sign up</Link>
        </p>
    </div>
</template>
