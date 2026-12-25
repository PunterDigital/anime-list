<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { useForm } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'
import AppField from '@/Components/ui/AppField.vue'
import AppInputText from '@/Components/ui/AppInputText.vue'
import AppPassword from '@/Components/ui/AppPassword.vue'
import { useFormErrors } from '@/composables/useFormErrors'
import { browserZone } from '@/lib/timeZones'

defineOptions({ layout: AppLayout })

// Carried over from the login page: where to go once the account exists.
const props = defineProps<{ redirect?: string | null }>()

const redirectQuery = props.redirect ? { redirect: props.redirect } : {}

// Card 6664: the account starts in the browser's time zone, which only the browser knows.
onMounted(() => { form.timezone = browserZone() })

const form = useForm({
    timezone: '',
    name: '',
    username: '',
    email: '',
    password: '',
    password_confirmation: '',
    redirect: props.redirect ?? null,
})

const formEl = ref<HTMLFormElement | null>(null)
const { throttle, focusFirstError } = useFormErrors(form)

function submit() {
    form.post(route('register'), { onError: () => focusFirstError(formEl.value) })
}
</script>

<template>
    <Head title="Create Account" />
    <div class="max-w-md mx-auto mt-16">
        <h1 class="text-2xl font-bold mb-6">Create Account</h1>
        <form ref="formEl" class="space-y-4" @submit.prevent="submit">
            <AppField id="name" v-slot="{ field }" label="Name" :error="form.errors.name">
                <AppInputText v-bind="field" v-model="form.name" autocomplete="name" class="w-full" required autofocus />
            </AppField>
            <AppField
                id="username"
                v-slot="{ field }"
                label="Username"
                hint="Letters, numbers, hyphens and underscores."
                :error="form.errors.username"
            >
                <AppInputText
                    v-bind="field"
                    v-model="form.username"
                    autocomplete="username"
                    autocapitalize="none"
                    spellcheck="false"
                    class="w-full"
                    required
                />
            </AppField>
            <AppField id="email" v-slot="{ field }" label="Email" :error="form.errors.email">
                <AppInputText v-bind="field" v-model="form.email" type="email" autocomplete="email" class="w-full" required />
            </AppField>
            <AppField id="password" v-slot="{ field }" label="Password" hint="At least 8 characters." :error="form.errors.password">
                <AppPassword
                    v-bind="field"
                    v-model="form.password"
                    toggle-mask
                    autocomplete="new-password"
                    class="w-full"
                    input-class="w-full"
                    required
                />
            </AppField>
            <AppField id="password_confirmation" v-slot="{ field }" label="Confirm Password">
                <AppPassword
                    v-bind="field"
                    v-model="form.password_confirmation"
                    toggle-mask
                    autocomplete="new-password"
                    class="w-full"
                    input-class="w-full"
                    required
                />
            </AppField>
            <p v-if="throttle" role="alert" class="text-red-400 text-sm">{{ throttle }}</p>
            <button
                type="submit"
                :disabled="form.processing"
                class="w-full bg-primary-600 hover:bg-primary-700 text-white py-2 rounded-lg transition disabled:opacity-50"
            >
                Sign Up
            </button>
        </form>
        <p class="text-gray-500 text-sm mt-4 text-center">
            Already have an account? <Link :href="route('login', redirectQuery)" class="text-primary-400 hover:text-primary-300">Login</Link>
        </p>
    </div>
</template>
