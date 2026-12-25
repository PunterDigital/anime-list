<script setup lang="ts">
import { computed, ref } from 'vue'
import { useForm } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'
import AppField from '@/Components/ui/AppField.vue'
import AppInputText from '@/Components/ui/AppInputText.vue'
import AppPassword from '@/Components/ui/AppPassword.vue'
import { useFormErrors } from '@/composables/useFormErrors'

defineOptions({ layout: AppLayout })

const props = defineProps<{ token: string; email: string }>()

const form = useForm({
    token: props.token,
    email: props.email,
    password: '',
    password_confirmation: '',
})
const formEl = ref<HTMLFormElement | null>(null)
const { throttle, focusFirstError } = useFormErrors(form)

// An address only arrives broken when the link was cut off on its way.
const linkError = computed(() => form.errors.token ?? form.errors.email)

function submit() {
    form.post(route('password.store'), { onError: () => focusFirstError(formEl.value) })
}
</script>

<template>
    <Head title="Choose a new password">
        <meta name="robots" content="noindex,nofollow" />
    </Head>
    <div class="max-w-md mx-auto mt-16">
        <h1 class="text-2xl font-bold mb-6">Choose a new password</h1>
        <form ref="formEl" class="space-y-4" @submit.prevent="submit">
            <!-- Read-only, but on the form: it tells a password manager which account this is. -->
            <AppField id="email" v-slot="{ field }" label="Email">
                <AppInputText v-bind="field" :model-value="form.email" type="email" autocomplete="email" class="w-full text-gray-400" readonly />
            </AppField>
            <AppField id="password" v-slot="{ field }" label="New password" hint="At least 8 characters." :error="form.errors.password">
                <AppPassword
                    v-bind="field"
                    v-model="form.password"
                    toggle-mask
                    autocomplete="new-password"
                    class="w-full"
                    input-class="w-full"
                    required
                    autofocus
                />
            </AppField>
            <AppField id="password_confirmation" v-slot="{ field }" label="Confirm new password">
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
            <p v-if="linkError" role="alert" class="text-red-400 text-sm">
                {{ linkError }}
                <Link :href="route('password.request')" class="text-primary-400 hover:text-primary-300 underline">Send a new link</Link>
            </p>
            <p v-if="throttle" role="alert" class="text-red-400 text-sm">{{ throttle }}</p>
            <button
                type="submit"
                :disabled="form.processing"
                class="w-full bg-primary-600 hover:bg-primary-700 text-white py-2 rounded-lg transition disabled:opacity-50"
            >
                Change password
            </button>
        </form>
        <p class="text-gray-400 text-sm mt-6">
            This signs you out on every device and revokes your API tokens. Your passkeys keep working.
        </p>
    </div>
</template>
