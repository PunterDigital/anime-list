<script setup lang="ts">
import { computed, nextTick, onMounted, ref } from 'vue'
import { router, useForm, usePage } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'
import PageHeader from '@/Components/PageHeader.vue'
import type { User } from '@/types'
import AppField from '@/Components/ui/AppField.vue'
import AppInputText from '@/Components/ui/AppInputText.vue'
import AppTextarea from '@/Components/ui/AppTextarea.vue'
import AppSelect from '@/Components/ui/AppSelect.vue'
import AppPassword from '@/Components/ui/AppPassword.vue'
import AppButton from '@/Components/ui/AppButton.vue'
import AppToggleSwitch from '@/Components/ui/AppToggleSwitch.vue'
import { useListVisibility } from '@/composables/useListVisibility'
import { Passkeys } from '@laravel/passkeys'
import DeleteAccountSection from '@/Components/DeleteAccountSection.vue'
import ConnectedAppsSection from '@/Components/ConnectedAppsSection.vue'
import EmailProofNotice from '@/Components/EmailProofNotice.vue'
import { useFeature } from '@/composables/useFeature'
import { deviceName } from '@/lib/deviceName'
import { http, isHttpError } from '@/lib/http'
import { useToast } from '@/composables/useToast'
import { useFormErrors } from '@/composables/useFormErrors'

defineOptions({ layout: AppLayout })

interface ApiToken {
    id: number
    name: string
    last_used_at: string | null
    last_used_ip: string | null
    last_used_user_agent: string | null
    created_at: string
    can_read: boolean
    can_write: boolean
    /** null for a token from before card 7145. */
    expires_at: string | null
}

interface NewApiToken {
    name: string
    plain_text: string
}

interface Passkey {
    id: string
    alias: string
    enabled: boolean
    created_at: string | null
    last_used_at: string | null
}

const props = defineProps<{
    timezones: string[]
    publicApiEnabled: boolean
    apiTokens: ApiToken[]
    passkeys: Passkey[]
    mcpUrl: string
    emailProof: { missing: boolean; new_address: string | null }
    connectedApps: { id: string; name: string; host: string; read_only: boolean; last_used_at: string | null }[]
}>()

const page = usePage<{
    auth: { user: User }
    flash: { message?: string }
}>()
const user = computed(() => page.props.auth.user)
const canDeleteAccount = useFeature('account-deletion')

const profileForm = useForm({
    name: user.value.name,
    username: user.value.username,
    email: user.value.email,
    bio: user.value.bio ?? '',
    timezone: user.value.timezone,
    avatar_url: user.value.avatar_url ?? '',
    current_password: '',
})

// Saves by itself, not with "Save Profile" (card 6662).
const { isPublic: listIsPublic, save: saveVisibility } = useListVisibility()

// A new email address needs the current password (card 5529).
const emailChanged = computed(
    () => profileForm.email.trim().toLowerCase() !== (user.value.email ?? '').toLowerCase(),
)

const passwordForm = useForm({
    current_password: '',
    password: '',
    password_confirmation: '',
})

const profileFormEl = ref<HTMLFormElement | null>(null)
const passwordFormEl = ref<HTMLFormElement | null>(null)
const profileErrors = useFormErrors(profileForm)
const { throttle: profileThrottle } = profileErrors
const passwordErrors = useFormErrors(passwordForm)
const { throttle: passwordThrottle } = passwordErrors

function submitProfile() {
    profileForm.patch(route('settings.profile'), {
        preserveScroll: true,
        onSuccess: () => {
            profileForm.reset('current_password')
            // A new address waits for its link (card 7150).
            profileForm.email = user.value.email
        },
        onError: () => profileErrors.focusFirstError(profileFormEl.value),
    })
}

function submitPassword() {
    passwordForm.patch(route('settings.password'), {
        preserveScroll: true,
        onSuccess: () => {
            passwordForm.reset()
        },
        onError: () => passwordErrors.focusFirstError(passwordFormEl.value),
    })
}

const timezoneOptions = computed(() =>
    props.timezones.map(tz => ({ label: tz, value: tz }))
)

// ── API tokens ──────────────────────────────────────────────────────────────

const tokenName = ref('')
const tokenPassword = ref('')
const tokenAccess = ref('read')
const TOKEN_ACCESS = [
    { label: 'Read my list', value: 'read', abilities: ['list:read'] },
    { label: 'Read and change my list', value: 'both', abilities: ['list:read', 'list:write'] },
    { label: 'Change my list, not read it', value: 'write', abilities: ['list:write'] },
]
const tokenError = ref<string | null>(null)
const tokenBusy = ref(false)
// Only here: as a page prop the browser would keep it in its history (card 7140).
const justCreatedToken = ref<NewApiToken | null>(null)
const revokingId = ref<number | null>(null)

async function submitTokenForm() {
    if (tokenBusy.value) return
    tokenBusy.value = true
    tokenError.value = null
    try {
        // A new way in needs the password first, like a passkey (card 7145).
        await http.post(route('settings.confirm-password'), { password: tokenPassword.value })
        const abilities = TOKEN_ACCESS.find(access => access.value === tokenAccess.value)?.abilities
        justCreatedToken.value = (await http.post<NewApiToken>(route('settings.api-tokens.store'), { name: tokenName.value, abilities })).data
        tokenName.value = ''
        tokenPassword.value = ''
        router.reload({ only: ['apiTokens'] })
    } catch (e) {
        const message = isHttpError(e) && [422, 429].includes(e.response.status) ? e.response.data?.message : null
        tokenError.value = message || "The token wasn't created. Try again."
    } finally {
        tokenBusy.value = false
    }
}

function revokeToken(token: ApiToken) {
    const confirmed = window.confirm(
        `Revoke "${token.name}"? Any clients using this token will stop working immediately.`,
    )
    if (!confirmed) return

    revokingId.value = token.id
    router.delete(route('settings.api-tokens.destroy', { token: token.id }), {
        preserveScroll: true,
        onFinish: () => {
            revokingId.value = null
        },
    })
}

function dismissNewToken() {
    justCreatedToken.value = null
}

const toast = useToast()
const tokenCopied = ref(false)

// The token is only shown once, so say whether the copy worked (card 6695).
async function copyToken(value: string) {
    try {
        await navigator.clipboard.writeText(value)
        tokenCopied.value = true
        setTimeout(() => { tokenCopied.value = false }, 3000)
    } catch {
        toast.add({ severity: 'error', summary: "Couldn't copy", detail: 'Select the token and copy it yourself.', life: 6000 })
    }
}

// The server doesn't know the visitor's format or time zone, so its HTML and the browser's
// first render both say UTC; the visitor's own takes over right after (card 6516).
const mounted = ref(false)
onMounted(() => {
    mounted.value = true
})

function formatWhen(iso: string | null): string {
    if (!iso) return 'never'
    const date = new Date(iso)
    return mounted.value ? date.toLocaleString() : `${date.toISOString().slice(0, 16).replace('T', ' ')} UTC`
}

// ── Passkeys ────────────────────────────────────────────────────────────────

const passkeySupported = ref(false)
const passkeyError = ref<string | null>(null)
const passkeyBusy = ref(false)
const passkeyAlias = ref('')
const passkeyPassword = ref('')
const passkeyDeletingId = ref<string | null>(null)

onMounted(() => {
    passkeySupported.value = Passkeys.isSupported()
})

async function addPasskey() {
    passkeyError.value = null
    passkeyBusy.value = true
    const alias = passkeyAlias.value.trim() || deviceName(navigator.userAgent, props.passkeys.map((passkey) => passkey.alias))

    // Adding a passkey needs the password first (card 5529).
    try {
        await http.post(route('settings.confirm-password'), { password: passkeyPassword.value })
    } catch (e) {
        const data = isHttpError(e) ? e.response?.data as { message?: string; errors?: { password?: string[] } } | undefined : undefined
        passkeyError.value = data?.errors?.password?.[0] ?? data?.message ?? "Couldn't confirm your password."
        passkeyBusy.value = false
        return
    }

    try {
        await Passkeys.register({
            name: alias,
            routes: {
                options: route('settings.passkeys.options'),
                submit: route('settings.passkeys.store'),
            },
        })

        passkeyAlias.value = ''
        passkeyPassword.value = ''
        router.reload({ only: ['passkeys'] })
    } catch (e) {
        passkeyError.value = e instanceof Error ? e.message : "Couldn't register passkey."
    } finally {
        passkeyBusy.value = false
    }
}

const renamingId = ref<string | null>(null)
const renameForm = useForm({ alias: '' })

function startRename(passkey: Passkey) {
    renameForm.clearErrors()
    renameForm.alias = passkey.alias
    renamingId.value = passkey.id
    void nextTick(() => document.getElementById(`passkey-name-${passkey.id}`)?.focus())
}

function stopRename(passkey: Passkey) {
    renamingId.value = null
    void nextTick(() => document.getElementById(`passkey-rename-${passkey.id}`)?.focus())
}

function renamePasskey(passkey: Passkey) {
    renameForm.patch(route('settings.passkeys.update', { passkey: passkey.id }), {
        preserveScroll: true,
        onSuccess: () => stopRename(passkey),
    })
}

function deletePasskey(passkey: Passkey) {
    if (!window.confirm(`Remove "${passkey.alias}"? You won't be able to sign in with this passkey anymore.`)) {
        return
    }

    passkeyDeletingId.value = passkey.id
    router.delete(route('settings.passkeys.destroy', { passkey: passkey.id }), {
        preserveScroll: true,
        onFinish: () => {
            passkeyDeletingId.value = null
        },
    })
}

function tokenAbilities(token: ApiToken): string {
    if (token.can_read && token.can_write) return 'Can read and change your list'
    return token.can_read ? 'Can read your list' : 'Can change your list, not read it'
}

function summariseUserAgent(ua: string | null): string {
    if (!ua) return 'Unknown device'
    // Very small heuristic — enough to tell a browser from a CLI/extension.
    if (/Chrome\/\S+/.test(ua) && /AniTrack/i.test(ua)) return 'AniTrack Chrome Extension'
    if (/Chrome\/\S+/.test(ua)) return 'Chrome'
    if (/Firefox\/\S+/.test(ua)) return 'Firefox'
    if (/Safari\/\S+/.test(ua) && !/Chrome/.test(ua)) return 'Safari'
    if (/curl\/\S+/i.test(ua)) return 'curl'
    if (/PostmanRuntime/i.test(ua)) return 'Postman'
    return ua.slice(0, 60)
}
</script>

<template>
    <Head title="Settings" />
    <div class="max-w-2xl mx-auto space-y-8">
        <PageHeader title="Settings" />

        <!-- Profile Section -->
        <div class="bg-gray-900 border border-gray-800 rounded-xl p-6">
            <h2 class="text-lg font-semibold mb-4">Profile</h2>
            <EmailProofNotice v-if="emailProof.missing || emailProof.new_address" :email="user.email" :new-address="emailProof.new_address" />
            <form ref="profileFormEl" class="space-y-4" @submit.prevent="submitProfile">
                <AppField
                    id="settings-name"
                    v-slot="{ field }"
                    label="Name"
                    :error="profileForm.errors.name"
                >
                    <AppInputText
                        v-bind="field"
                        v-model="profileForm.name"
                        class="w-full"
                        autocomplete="name"
                    />
                </AppField>

                <AppField
                    id="settings-username"
                    v-slot="{ field }"
                    label="Username"
                    :hint="`Your profile URL: /user/${profileForm.username || '...'}`"
                    :error="profileForm.errors.username"
                >
                    <AppInputText
                        v-bind="field"
                        v-model="profileForm.username"
                        class="w-full"
                        autocomplete="username"
                    />
                </AppField>

                <AppField
                    id="settings-email"
                    v-slot="{ field }"
                    label="Email"
                    :error="profileForm.errors.email"
                >
                    <AppInputText
                        v-bind="field"
                        v-model="profileForm.email"
                        type="email"
                        class="w-full"
                        autocomplete="email"
                    />
                </AppField>

                <AppField
                    v-if="emailChanged || profileForm.errors.current_password"
                    id="profile-current-password"
                    v-slot="{ field }"
                    label="Current password"
                    hint="Needed to change your email address."
                    :error="profileForm.errors.current_password"
                >
                    <AppPassword
                        v-bind="field"
                        v-model="profileForm.current_password"
                        toggle-mask
                        autocomplete="current-password"
                        class="w-full"
                        input-class="w-full"
                    />
                </AppField>

                <AppField
                    id="settings-bio"
                    v-slot="{ field }"
                    label="Bio"
                    :error="profileForm.errors.bio"
                >
                    <AppTextarea
                        v-bind="field"
                        v-model="profileForm.bio"
                        rows="3"
                        class="w-full"
                    />
                </AppField>

                <AppField
                    id="settings-timezone"
                    v-slot="{ field }"
                    label="Timezone"
                    :error="profileForm.errors.timezone"
                >
                    <AppSelect
                        v-bind="field"
                        v-model="profileForm.timezone"
                        aria-label="Timezone"
                        :options="timezoneOptions"
                        option-label="label"
                        option-value="value"
                        filter
                        class="w-full"
                    />
                </AppField>

                <AppField
                    id="settings-avatar-url"
                    v-slot="{ field }"
                    label="Avatar URL"
                    :error="profileForm.errors.avatar_url"
                >
                    <AppInputText
                        v-bind="field"
                        v-model="profileForm.avatar_url"
                        class="w-full"
                        placeholder="https://example.com/avatar.jpg"
                    />
                </AppField>

                <div class="flex items-center gap-3">
                    <AppToggleSwitch id="settings-list-is-public" v-model="listIsPublic" @update:model-value="saveVisibility" />
                    <label for="settings-list-is-public" class="text-sm text-gray-400">
                        Make my anime list public <span class="text-gray-500">(saves right away)</span>
                    </label>
                </div>

                <p v-if="profileThrottle" role="alert" class="text-red-400 text-sm">{{ profileThrottle }}</p>
                <AppButton
                    type="submit"
                    label="Save Profile"
                    :loading="profileForm.processing"
                    :disabled="profileForm.processing"
                />
            </form>
        </div>

        <!-- Password Section -->
        <div class="bg-gray-900 border border-gray-800 rounded-xl p-6">
            <h2 class="text-lg font-semibold mb-4">Change Password</h2>
            <form ref="passwordFormEl" class="space-y-4" @submit.prevent="submitPassword">
                <AppField
                    id="settings-current-password"
                    v-slot="{ field }"
                    label="Current Password"
                    :error="passwordForm.errors.current_password"
                >
                    <AppPassword
                        v-bind="field"
                        v-model="passwordForm.current_password"
                        toggle-mask
                        class="w-full"
                        input-class="w-full"
                        autocomplete="current-password"
                    />
                </AppField>

                <AppField
                    id="settings-new-password"
                    v-slot="{ field }"
                    label="New Password"
                    hint="At least 8 characters."
                    :error="passwordForm.errors.password"
                >
                    <AppPassword
                        v-bind="field"
                        v-model="passwordForm.password"
                        toggle-mask
                        class="w-full"
                        input-class="w-full"
                        autocomplete="new-password"
                    />
                </AppField>

                <AppField
                    id="settings-new-password-confirmation"
                    v-slot="{ field }"
                    label="Confirm New Password"
                >
                    <AppPassword
                        v-bind="field"
                        v-model="passwordForm.password_confirmation"
                        toggle-mask
                        class="w-full"
                        input-class="w-full"
                        autocomplete="new-password"
                    />
                </AppField>

                <p v-if="passwordThrottle" role="alert" class="text-red-400 text-sm">{{ passwordThrottle }}</p>
                <AppButton
                    type="submit"
                    label="Change Password"
                    severity="secondary"
                    :loading="passwordForm.processing"
                    :disabled="passwordForm.processing"
                />
            </form>
        </div>

        <!-- Passkeys Section -->
        <div class="bg-gray-900 border border-gray-800 rounded-xl p-6">
            <h2 class="text-lg font-semibold mb-1">Passkeys</h2>
            <p class="text-sm text-gray-400 mb-4">
                Sign in without a password using a security key (e.g. YubiKey), your device's biometrics, or another authenticator.
            </p>

            <div
                v-if="!passkeySupported"
                class="text-sm text-amber-300 bg-amber-950/40 border border-amber-800 rounded-lg p-3 mb-4"
            >
                Your browser doesn't support passkeys. Try the latest Chrome, Firefox, or Safari.
            </div>

            <form v-else class="flex flex-wrap gap-2 mb-6" @submit.prevent="addPasskey">
                <div class="flex-1 min-w-48">
                    <AppInputText
                        v-model="passkeyAlias"
                        placeholder="Name (optional), e.g. YubiKey 5C"
                        aria-label="Passkey name"
                        class="w-full"
                        :disabled="passkeyBusy"
                    />
                </div>
                <div class="flex-1 min-w-48">
                    <AppPassword
                        v-model="passkeyPassword"
                        placeholder="Current password"
                        aria-label="Current password for the new passkey"
                        autocomplete="current-password"
                        required
                        class="w-full"
                        input-class="w-full"
                        :disabled="passkeyBusy"
                    />
                </div>
                <AppButton
                    type="submit"
                    :label="passkeyBusy ? 'Waiting for passkey…' : 'Add passkey'"
                    :loading="passkeyBusy"
                    :disabled="passkeyBusy"
                />
            </form>

            <p v-if="passkeyError" class="text-red-400 text-sm mb-4">{{ passkeyError }}</p>

            <div v-if="passkeys.length === 0" class="text-sm text-gray-500">
                No passkeys yet. Add one above to enable passwordless sign-in.
            </div>

            <ul v-else class="divide-y divide-gray-800">
                <li
                    v-for="passkey in passkeys"
                    :key="passkey.id"
                    class="py-3 flex items-start justify-between gap-3"
                >
                    <form
                        v-if="renamingId === passkey.id"
                        class="flex min-w-0 flex-1 flex-wrap items-start gap-2"
                        @submit.prevent="renamePasskey(passkey)"
                        @keydown.esc="stopRename(passkey)"
                    >
                        <div class="min-w-48 flex-1">
                            <AppInputText
                                :id="`passkey-name-${passkey.id}`"
                                v-model="renameForm.alias"
                                :aria-label="`New name for ${passkey.alias}`"
                                class="w-full"
                                maxlength="50"
                                required
                                :invalid="!!renameForm.errors.alias"
                            />
                            <p v-if="renameForm.errors.alias" class="text-red-400 text-sm mt-1">{{ renameForm.errors.alias }}</p>
                        </div>
                        <AppButton type="submit" size="small" label="Save name" :loading="renameForm.processing" />
                        <AppButton size="small" label="Cancel" severity="secondary" text @click="stopRename(passkey)" />
                    </form>
                    <div v-else class="min-w-0 flex-1">
                        <div class="font-medium truncate">{{ passkey.alias }}</div>
                        <div class="text-xs text-gray-400 mt-0.5">
                            Added {{ formatWhen(passkey.created_at) }} ·
                            {{ passkey.last_used_at ? `Last used ${formatWhen(passkey.last_used_at)}` : 'Not used yet' }}
                        </div>
                    </div>
                    <AppButton
                        v-if="renamingId !== passkey.id"
                        :id="`passkey-rename-${passkey.id}`"
                        size="small"
                        label="Rename"
                        severity="secondary"
                        outlined
                        :aria-label="`Rename ${passkey.alias}`"
                        @click="startRename(passkey)"
                    />
                    <AppButton
                        v-if="renamingId !== passkey.id"
                        type="button"
                        size="small"
                        label="Remove"
                        severity="danger"
                        outlined
                        :loading="passkeyDeletingId === passkey.id"
                        :disabled="passkeyDeletingId === passkey.id"
                        @click="deletePasskey(passkey)"
                    />
                </li>
            </ul>
        </div>

        <!-- API Tokens Section -->
        <div
            v-if="publicApiEnabled"
            class="bg-gray-900 border border-gray-800 rounded-xl p-6"
        >
            <h2 class="text-lg font-semibold mb-1">API Tokens</h2>
            <p class="text-sm text-gray-400 mb-4">
                Issue tokens for third-party integrations.
                You pick what each token can do, and it lasts 12 months at most. We email you two weeks before one ends. Treat them like passwords.
                See the <Link :href="route('developers')" class="text-primary-400 underline hover:text-primary-300">developer docs</Link>
                for endpoint details.
            </p>

            <!-- Plain-text display for a token that was just created. -->
            <div
                v-if="justCreatedToken"
                class="bg-amber-950/40 border border-amber-800 rounded-lg p-4 mb-4"
            >
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0 flex-1">
                        <p class="text-amber-300 text-sm font-medium mb-1">
                            Copy your token now — you won't be able to see it again.
                        </p>
                        <p class="text-gray-400 text-xs mb-2">
                            <strong>{{ justCreatedToken.name }}</strong>
                        </p>
                        <code
                            class="block w-full break-all bg-gray-950 border border-gray-800 rounded px-3 py-2 text-sm font-mono text-amber-200"
                        >{{ justCreatedToken.plain_text }}</code>
                    </div>
                    <div class="flex flex-col gap-2 shrink-0">
                        <span role="status" class="sr-only">{{ tokenCopied ? 'Token copied' : '' }}</span>
                        <AppButton
                            type="button"
                            size="small"
                            :label="tokenCopied ? 'Copied' : 'Copy'"
                            severity="secondary"
                            @click="copyToken(justCreatedToken.plain_text)"
                        />
                        <AppButton
                            type="button"
                            size="small"
                            label="Dismiss"
                            severity="secondary"
                            text
                            @click="dismissNewToken"
                        />
                    </div>
                </div>
            </div>

            <!-- Create form -->
            <form class="flex flex-wrap gap-2 mb-6" data-test="new-token" @submit.prevent="submitTokenForm">
                <div class="w-full">
                    <AppInputText
                        v-model="tokenName"
                        aria-label="Token name"
                        :aria-describedby="tokenError ? 'token-name-error' : undefined"
                        placeholder="e.g. Chrome Extension — Work Laptop"
                        class="w-full"
                        :invalid="!!tokenError"
                    />
                    <p v-if="tokenError" id="token-name-error" role="alert" class="text-red-400 text-sm mt-1">
                        {{ tokenError }}
                    </p>
                </div>
                <div class="flex-1 min-w-48">
                    <AppSelect
                        v-model="tokenAccess"
                        aria-label="What the token can do"
                        :options="TOKEN_ACCESS"
                        option-label="label"
                        option-value="value"
                        class="w-full"
                    />
                </div>
                <div class="flex-1 min-w-48">
                    <AppPassword
                        v-model="tokenPassword"
                        placeholder="Current password"
                        aria-label="Current password for the new token"
                        autocomplete="current-password"
                        required
                        class="w-full"
                        input-class="w-full"
                        :disabled="tokenBusy"
                    />
                </div>
                <AppButton
                    type="submit"
                    label="Create Token"
                    :loading="tokenBusy"
                    :disabled="tokenBusy || tokenName.trim().length === 0"
                />
            </form>

            <!-- Token list -->
            <div v-if="apiTokens.length === 0" class="text-sm text-gray-500">
                No tokens yet. Create one above to get started.
            </div>

            <ul v-else class="divide-y divide-gray-800">
                <li
                    v-for="token in apiTokens"
                    :key="token.id"
                    class="py-3 flex items-start justify-between gap-3"
                >
                    <div class="min-w-0 flex-1">
                        <div class="flex items-center gap-2">
                            <span class="font-medium truncate">{{ token.name }}</span>
                        </div>
                        <div class="text-xs text-gray-500 mt-1 space-x-2">
                            <span>Last used: {{ formatWhen(token.last_used_at) }}</span>
                            <span v-if="token.last_used_ip">· from {{ token.last_used_ip }}</span>
                            <span v-if="token.last_used_user_agent">
                                · {{ summariseUserAgent(token.last_used_user_agent) }}
                            </span>
                        </div>
                        <div class="text-xs text-gray-600 mt-0.5">
                            {{ tokenAbilities(token) }} · Created {{ formatWhen(token.created_at) }} ·
                            {{ token.expires_at ? `Ends ${formatWhen(token.expires_at)}` : 'No end date' }}
                        </div>
                    </div>
                    <AppButton
                        type="button"
                        size="small"
                        label="Revoke"
                        severity="danger"
                        outlined
                        :loading="revokingId === token.id"
                        :disabled="revokingId === token.id"
                        @click="revokeToken(token)"
                    />
                </li>
            </ul>
        </div>

        <ConnectedAppsSection :url="mcpUrl" :apps="connectedApps" :format-when="formatWhen" />

        <DeleteAccountSection v-if="canDeleteAccount" :is-admin="user.is_admin" :has-passkeys="passkeys.length > 0" />
    </div>
</template>
