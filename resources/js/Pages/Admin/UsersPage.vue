<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { router, usePage } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'
import AdminNav from '@/Components/AdminNav.vue'
import AppButton from '@/Components/ui/AppButton.vue'
import AppDialog from '@/Components/ui/AppDialog.vue'
import AppField from '@/Components/ui/AppField.vue'
import AppPassword from '@/Components/ui/AppPassword.vue'
import PaginationBar from '@/Components/PaginationBar.vue'
import UserAvatar from '@/Components/UserAvatar.vue'
import { http, isHttpError } from '@/lib/http'
import type { AdminUser } from '@/types/admin'
import type { PaginatedResponse } from '@/types/api'

defineOptions({ layout: AppLayout })

const props = defineProps<{
    users: PaginatedResponse<AdminUser>
    filters: { search: string | null }
}>()

const search = ref(props.filters.search ?? '')
// Not in the address: it is often somebody's email (card 7164).
const searchHeader = computed(() => ({ 'X-Search': encodeURIComponent(search.value) }))
let debounceTimer: ReturnType<typeof setTimeout> | null = null

watch(search, () => {
    if (debounceTimer) clearTimeout(debounceTimer)
    debounceTimer = setTimeout(() => {
        router.get(route('admin.users'), {}, {
            headers: searchHeader.value,
            preserveState: true,
            preserveScroll: true,
        })
    }, 300)
})

const confirmingDelete = ref<number | null>(null)

function formatDate(iso: string): string {
    return new Date(iso).toLocaleDateString('en-US', {
        month: 'short',
        day: 'numeric',
        year: 'numeric',
    })
}

// Card 7162: changing who is an admin needs your own password, and not for your own account.
const page = usePage<{ auth: { user: { id: number } | null } }>()
const ownId = computed(() => page.props.auth.user?.id)
const changing = ref<AdminUser | null>(null)
const changeOpen = ref(false)
const password = ref('')
const passwordError = ref<string | undefined>()
const busy = ref(false)

function askPassword(user: AdminUser) {
    changing.value = user
    password.value = ''
    passwordError.value = undefined
    changeOpen.value = true
}

async function toggleAdmin() {
    if (!changing.value || busy.value) return
    busy.value = true
    passwordError.value = undefined

    try {
        await http.post(route('settings.confirm-password'), { password: password.value })
    } catch (e) {
        const data = isHttpError(e) ? e.response?.data as { message?: string; errors?: { password?: string[] } } | undefined : undefined
        passwordError.value = data?.errors?.password?.[0] ?? data?.message ?? "Couldn't confirm your password."
        busy.value = false
        return
    }

    router.patch(route('admin.users.toggle-admin', { user: changing.value.id }), {}, {
        headers: searchHeader.value,
        preserveScroll: true,
        onFinish: () => {
            busy.value = false
            changeOpen.value = false
            password.value = ''
        },
    })
}

function deleteUser(userId: number) {
    router.delete(route('admin.users.destroy', { user: userId }), {
        headers: searchHeader.value,
        preserveScroll: true,
        onSuccess: () => { confirmingDelete.value = null },
    })
}
</script>

<template>
    <Head title="User Management" />

    <div class="mx-auto max-w-6xl space-y-6">
        <AdminNav />
        <div class="flex items-center justify-between">
            <div>
                <h1 class="text-2xl font-bold">Users</h1>
                <p class="mt-1 text-sm text-gray-400">{{ users.meta.total }} total users</p>
            </div>
            <Link
                :href="route('admin.dashboard')"
                class="text-sm text-gray-400 transition hover:text-gray-200"
            >
                &larr; Dashboard
            </Link>
        </div>

        <!-- Search -->
        <input
            v-model="search"
            type="text"
            placeholder="Search by name, email, or username..."
            class="w-full rounded-lg border border-gray-700 bg-gray-900 px-4 py-2.5 text-gray-200 placeholder-gray-500 outline-none transition focus:border-primary-500 focus:ring-1 focus:ring-primary-500"
        />

        <!-- Users Table -->
        <div class="overflow-x-auto rounded-xl border border-gray-800">
            <table class="w-full">
                <thead class="border-b border-gray-800 bg-gray-900">
                    <tr>
                        <th class="px-4 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-400">User</th>
                        <th class="hidden px-4 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-400 md:table-cell">Email</th>
                        <th class="hidden px-4 py-3 text-center text-xs font-medium uppercase tracking-wider text-gray-400 sm:table-cell">Anime</th>
                        <th class="hidden px-4 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-400 lg:table-cell">Joined</th>
                        <th class="px-4 py-3 text-right text-xs font-medium uppercase tracking-wider text-gray-400">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-800">
                    <tr
                        v-for="user in users.data"
                        :key="user.id"
                        class="bg-gray-950 transition hover:bg-gray-900"
                    >
                        <td class="px-4 py-3">
                            <div class="flex items-center gap-3">
                                <UserAvatar :name="user.name" :avatar-url="user.avatar_url" size="sm" />
                                <div>
                                    <div class="font-medium text-gray-200">
                                        {{ user.name }}
                                        <span v-if="user.is_admin" class="ml-1 rounded bg-primary-600/20 px-1.5 py-0.5 text-[10px] font-semibold text-primary-400">
                                            ADMIN
                                        </span>
                                    </div>
                                    <div class="text-xs text-gray-500">@{{ user.username }}</div>
                                </div>
                            </div>
                        </td>
                        <td class="hidden px-4 py-3 text-sm text-gray-400 md:table-cell">{{ user.email }}</td>
                        <td class="hidden px-4 py-3 text-center text-sm text-gray-400 sm:table-cell">{{ user.anime_count }}</td>
                        <td class="hidden px-4 py-3 text-sm text-gray-500 lg:table-cell">{{ formatDate(user.created_at) }}</td>
                        <td class="px-4 py-3 text-right">
                            <!-- Card 6933 -->
                            <p v-if="confirmingDelete === user.id" class="mb-2 ml-auto max-w-xs text-left text-xs text-gray-300" data-test="delete-warning">
                                {{ user.name }}'s account closes now and is erased in 14 days. They get an email, can't bring it back, and can only sign in to download their data.
                            </p>
                            <div class="flex items-center justify-end gap-2">
                                <button
                                    v-if="user.id !== ownId"
                                    class="rounded px-2.5 py-1 text-xs transition"
                                    :class="user.is_admin
                                        ? 'bg-yellow-600/20 text-yellow-400 hover:bg-yellow-600/30'
                                        : 'bg-gray-700 text-gray-300 hover:bg-gray-600'"
                                    @click="askPassword(user)"
                                >
                                    {{ user.is_admin ? 'Revoke Admin' : 'Make Admin' }}
                                </button>
                                <template v-if="confirmingDelete === user.id">
                                    <button
                                        class="rounded bg-red-600 px-2.5 py-1 text-xs text-white transition hover:bg-red-700"
                                        @click="deleteUser(user.id)"
                                    >
                                        Confirm
                                    </button>
                                    <button
                                        class="rounded px-2.5 py-1 text-xs text-gray-400 transition hover:text-gray-200"
                                        @click="confirmingDelete = null"
                                    >
                                        Cancel
                                    </button>
                                </template>
                                <button
                                    v-else
                                    class="rounded bg-red-600/20 px-2.5 py-1 text-xs text-red-400 transition hover:bg-red-600/30"
                                    @click="confirmingDelete = user.id"
                                >
                                    Delete
                                </button>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <PaginationBar
            :current-page="users.meta.current_page"
            :last-page="users.meta.last_page"
            :total="users.meta.total"
            :headers="searchHeader"
        />

        <AppDialog v-model:visible="changeOpen" :header="changing?.is_admin ? 'Revoke admin' : 'Make admin'" class="w-full max-w-md">
            <form class="space-y-4" @submit.prevent="toggleAdmin">
                <p class="text-sm text-gray-300">
                    <template v-if="changing?.is_admin">{{ changing.name }} can no longer open the admin pages.</template>
                    <template v-else>{{ changing?.name }} gets full access to the admin pages: everyone's accounts, the anime, the blog and the jobs.</template>
                </p>
                <AppField id="admin-password" v-slot="{ field }" label="Your password" :error="passwordError">
                    <AppPassword v-bind="field" v-model="password" toggle-mask class="w-full" input-class="w-full" autocomplete="current-password" required />
                </AppField>
                <div class="flex justify-end gap-2">
                    <AppButton type="button" label="Cancel" severity="secondary" text @click="changeOpen = false" />
                    <AppButton type="submit" :label="changing?.is_admin ? 'Revoke admin' : 'Make admin'" :loading="busy" />
                </div>
            </form>
        </AppDialog>
    </div>
</template>
