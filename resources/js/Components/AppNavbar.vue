<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { router, usePage } from '@inertiajs/vue3'
import type { User } from '@/types'
import SearchBar from '@/Components/SearchBar.vue'
import UserAvatar from '@/Components/UserAvatar.vue'
import { useDisclosure } from '@/composables/useDisclosure'
import { useFeature } from '@/composables/useFeature'
import { signInQuery } from '@/lib/signInQuery'

const props = defineProps<{
    user: User | null
    isAuthenticated: boolean
}>()

const showPlaylists = useFeature('playlists')
const page = usePage()
const comeBack = computed(() => signInQuery(page.url, page.component))

// Paths, not full addresses: they're compared with the page's own.
const to = (name: string, label: string) => ({ href: route(name, undefined, false), label })
const sections = [to('seasonal', 'Seasonal'), to('schedule', 'Schedule'), to('top.rated', 'Top'), to('anime.index', 'Browse')]
const mine = computed(() => (props.isAuthenticated
    ? [to('list', 'My List'), ...(showPlaylists.value ? [to('playlists.index', 'Playlists')] : [])]
    : []))

/** An anime's own page isn't Browse; /top/popular is Top. */
function current(href: string) {
    const path = page.url.split('?')[0]!
    return path === href || (href !== '/anime' && path.startsWith(`${href}/`)) ? 'page' : undefined
}

// The wide screen's search box isn't in the server HTML: phones would download it for nothing.
const mounted = ref(false)
onMounted(() => { mounted.value = true })

const menuOpen = useDisclosure('menu')
const searchOpen = useDisclosure('search')
const accountOpen = useDisclosure('account')

const link = 'text-gray-400 hover:text-gray-100 transition'
const linkTo = (href: string) => (current(href) ? 'text-gray-100 border-b-2 border-primary-400' : link)
const iconButton = 'p-1.5 text-gray-400 hover:text-gray-100 transition'
const menuItem = 'block w-full px-4 py-2 text-left text-sm text-gray-300 hover:bg-gray-800 hover:text-gray-100 aria-[current]:bg-gray-800'
const panel = 'absolute inset-x-0 top-full border-b border-gray-800 bg-gray-950 shadow-xl'
</script>

<template>
    <nav aria-label="Main" class="border-b border-gray-800 bg-gray-950/80 backdrop-blur-sm sticky top-0 z-50">
        <div class="container mx-auto px-4 flex items-center justify-between gap-2 h-16">
            <div class="flex shrink-0 items-center gap-2 md:gap-6">
                <div ref="menu" class="md:hidden">
                    <button type="button" :class="iconButton" class="-ml-1.5" aria-label="Menu" :aria-expanded="menuOpen" @click="menuOpen = !menuOpen">
                        <svg class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true">
                            <path :d="menuOpen ? 'M6 6l12 12M18 6L6 18' : 'M4 7h16M4 12h16M4 17h16'" />
                        </svg>
                    </button>
                    <div v-if="menuOpen" :class="panel" class="max-h-[calc(100dvh-4rem)] overflow-y-auto py-1">
                        <Link v-for="item in [...sections, ...mine]" :key="item.href" :href="item.href" :aria-current="current(item.href)" :class="menuItem">{{ item.label }}</Link>
                        <Link v-if="!isAuthenticated" :href="route('login', comeBack)" :class="menuItem">Login</Link>
                    </div>
                </div>
                <Link :href="route('home')" class="flex items-center gap-2 text-xl font-bold text-primary-400 max-[24rem]:gap-1.5 max-[24rem]:text-lg">
                    <img src="/icons/shiori-96.webp" alt="" width="32" height="32" class="size-8 rounded-lg max-[24rem]:size-6" />
                    <span class="max-[22rem]:sr-only">AniTrack</span>
                </Link>
                <div class="hidden md:flex items-center gap-4">
                    <Link v-for="item in sections" :key="item.href" :href="item.href" :aria-current="current(item.href)" :class="linkTo(item.href)">{{ item.label }}</Link>
                </div>
            </div>
            <div class="hidden h-10 min-w-0 max-w-xs flex-1 lg:block">
                <SearchBar v-if="mounted" placeholder="Search" />
            </div>
            <div class="flex min-w-0 items-center gap-2 sm:gap-4">
                <div ref="search" class="lg:hidden">
                    <button type="button" :class="iconButton" aria-label="Search" :aria-expanded="searchOpen" @click="searchOpen = !searchOpen">
                        <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true">
                            <path d="M20 20l-4.5-4.5M10.5 17a6.5 6.5 0 100-13 6.5 6.5 0 000 13z" />
                        </svg>
                    </button>
                    <div v-if="searchOpen" :class="panel" class="p-4">
                        <SearchBar placeholder="Search" autofocus />
                    </div>
                </div>
                <template v-if="isAuthenticated && user">
                    <Link
                        v-for="(item, index) in mine"
                        :key="item.href"
                        :href="item.href"
                        :aria-current="current(item.href)"
                        :class="[linkTo(item.href), index ? 'hidden md:inline' : 'whitespace-nowrap']"
                    >
                        {{ item.label }}
                    </Link>
                    <div ref="account" class="relative min-w-0">
                        <button
                            type="button"
                            class="flex max-w-full items-center gap-2 text-gray-400 hover:text-gray-100 transition"
                            :aria-label="`Account menu, ${user.name}`"
                            :aria-expanded="accountOpen"
                            @click="accountOpen = !accountOpen"
                        >
                            <UserAvatar :name="user.name" :avatar-url="user.avatar_url" size="sm" class="shrink-0" />
                            <span class="hidden max-w-32 truncate sm:inline">{{ user.name }}</span>
                        </button>
                        <div
                            v-if="accountOpen"
                            class="absolute right-0 mt-2 w-48 bg-gray-900 border border-gray-700 rounded-lg shadow-xl py-1"
                        >
                            <Link :href="route('profile.show', { user: user.username })" :class="menuItem">Profile</Link>
                            <Link :href="route('settings')" :class="menuItem">Settings</Link>
                            <!-- A full page load (card 5710): admin route names are only in
                                 the route list of a page loaded as an admin. -->
                            <a v-if="user.is_admin" href="/admin" :class="menuItem">Admin</a>
                            <hr class="border-gray-700 my-1" />
                            <button type="button" :class="menuItem" @click="router.post(route('logout'))">Logout</button>
                        </div>
                    </div>
                </template>
                <template v-else>
                    <Link :href="route('login', comeBack)" class="max-[22rem]:hidden" :class="link">Login</Link>
                    <!-- The look of a small AppButton, whose list of classes is a quarter KB in every page's HTML. -->
                    <Link :href="route('register', comeBack)" class="whitespace-nowrap rounded-lg bg-control-accent px-3 py-2 text-sm font-medium text-control-on-accent transition hover:bg-control-accent-hover">Sign Up</Link>
                </template>
            </div>
        </div>
    </nav>
</template>
