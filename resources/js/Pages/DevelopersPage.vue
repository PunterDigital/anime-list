<script setup lang="ts">
import { computed, ref } from 'vue'
import AppLayout from '@/Layouts/AppLayout.vue'
import PageHeader from '@/Components/PageHeader.vue'
import CodeBlock from '@/Components/CodeBlock.vue'
import { LIST_STATUSES } from '@/types'

defineOptions({ layout: AppLayout })

const REQUEST_HEADERS = `Authorization: Bearer YOUR_TOKEN
Content-Type: application/json
Accept: application/json`

const ERROR_EXAMPLE = `{
  "message": "The given data was invalid.",
  "errors": {
    "status": ["The status field is required."]
  }
}`

const PAGE_EXAMPLE = `{
  "data": [ … ],
  "total": 187,
  "meta": { "current_page": 2, "last_page": 8, "per_page": 24 }
}`

const props = defineProps<{
    apiBaseUrl: string
}>()

interface Endpoint {
    id: string
    method: 'GET' | 'POST' | 'PATCH' | 'DELETE'
    path: string
    title: string
    auth: 'bearer' | 'credentials' | 'none'
    description: string
    params?: Array<{ name: string; in: 'query' | 'body' | 'path'; type: string; required?: boolean; notes?: string }>
    example: string
}

type Param = NonNullable<Endpoint['params']>[number]

interface Section {
    id: string
    title: string
    endpoints: Endpoint[]
}

const PAGING: Param[] = [
    { name: 'page', in: 'query', type: 'integer', notes: 'Page number, from 1' },
    { name: 'per_page', in: 'query', type: 'integer', notes: '1–100, default 24' },
]

const sections: Section[] = [
    {
        id: 'auth',
        title: 'Authentication',
        endpoints: [
            {
                id: 'issue-token',
                method: 'POST',
                path: '/auth/token',
                title: 'Issue a token',
                auth: 'credentials',
                description:
                    'Exchange an AniTrack email and password for a bearer token. Returns the plain-text token once — store it securely. Subject to the strict auth rate limit (5 requests / minute / IP).',
                params: [
                    { name: 'email', in: 'body', type: 'string', required: true },
                    { name: 'password', in: 'body', type: 'string', required: true },
                    { name: 'device_name', in: 'body', type: 'string', required: true, notes: 'Shown on your settings page so you can identify the client. Max 120 chars.' },
                    { name: 'abilities', in: 'body', type: 'array', notes: '"list:read", "list:write" or both. Default: both.' },
                ],
                example: `curl -X POST {BASE}/auth/token \\
  -H "Content-Type: application/json" \\
  -d '{"email":"you@example.com","password":"…","device_name":"My Integration"}'`,
            },
            {
                id: 'list-tokens',
                method: 'GET',
                path: '/auth/tokens',
                title: 'List tokens',
                auth: 'bearer',
                description: 'List your active API tokens (same data shown in the settings page). Needs list:write.',
                example: `curl {BASE}/auth/tokens \\
  -H "Authorization: Bearer YOUR_TOKEN"`,
            },
            {
                id: 'revoke-current',
                method: 'DELETE',
                path: '/auth/token',
                title: 'Revoke the current token',
                auth: 'bearer',
                description: 'Revoke the token used on this request. Useful for client "sign out" flows.',
                example: `curl -X DELETE {BASE}/auth/token \\
  -H "Authorization: Bearer YOUR_TOKEN"`,
            },
            {
                id: 'revoke-specific',
                method: 'DELETE',
                path: '/auth/tokens/{id}',
                title: 'Revoke a specific token',
                auth: 'bearer',
                description: 'Revoke another token belonging to your account. Needs list:write.',
                params: [
                    { name: 'id', in: 'path', type: 'integer', required: true },
                ],
                example: `curl -X DELETE {BASE}/auth/tokens/42 \\
  -H "Authorization: Bearer YOUR_TOKEN"`,
            },
        ],
    },
    {
        id: 'user',
        title: 'Current User',
        endpoints: [
            {
                id: 'get-me',
                method: 'GET',
                path: '/user',
                title: 'Fetch the authenticated user',
                auth: 'bearer',
                description: 'Returns the profile of the user who owns the bearer token.',
                example: `curl {BASE}/user \\
  -H "Authorization: Bearer YOUR_TOKEN"`,
            },
        ],
    },
    {
        id: 'anime',
        title: 'Anime',
        endpoints: [
            {
                id: 'search',
                method: 'GET',
                path: '/anime/search',
                title: 'Search the catalogue',
                auth: 'bearer',
                description: 'Full-text search across English, Romaji and native titles. Adult titles are excluded.',
                params: [
                    { name: 'q', in: 'query', type: 'string', required: true, notes: '2–200 characters' },
                    { name: 'limit', in: 'query', type: 'integer', notes: '1–50, default 20' },
                ],
                example: `curl "{BASE}/anime/search?q=naruto&limit=5" \\
  -H "Authorization: Bearer YOUR_TOKEN"`,
            },
            {
                id: 'browse',
                method: 'GET',
                path: '/anime',
                title: 'Browse the catalogue',
                auth: 'bearer',
                description: 'Titles with the same filters and sorts as the Browse page, one page at a time. Separate several values with commas. An unknown filter or sort answers 400 with the ones you can use.',
                params: [
                    { name: 'filter[search]', in: 'query', type: 'string', notes: 'Words from a title' },
                    { name: 'filter[genre]', in: 'query', type: 'string', notes: 'Genre names; a title has to have all of them' },
                    { name: 'filter[format]', in: 'query', type: 'string', notes: 'Any of TV, TV_SHORT, MOVIE, OVA, ONA, SPECIAL, MUSIC' },
                    { name: 'filter[status]', in: 'query', type: 'string', notes: 'Any of RELEASING, FINISHED, NOT_YET_RELEASED, CANCELLED, HIATUS' },
                    { name: 'filter[season]', in: 'query', type: 'string', notes: 'WINTER, SPRING, SUMMER or FALL' },
                    { name: 'filter[season_year]', in: 'query', type: 'integer', notes: 'One year' },
                    { name: 'filter[year_from]', in: 'query', type: 'integer', notes: 'This year or later' },
                    { name: 'filter[year_to]', in: 'query', type: 'integer', notes: 'This year or earlier' },
                    { name: 'filter[studio]', in: 'query', type: 'integer', notes: 'Studio IDs; any of them' },
                    { name: 'sort', in: 'query', type: 'string', notes: 'popularity, average_score, trending, favourites, title_romaji, season_year, aired_from or upcoming. A minus in front turns the order around. Default -popularity; -aired_from leaves out what has not aired yet' },
                    ...PAGING,
                ],
                example: `curl -g "{BASE}/anime?filter[genre]=Action,Drama&filter[year_from]=2020&sort=-average_score" \\
  -H "Authorization: Bearer YOUR_TOKEN"`,
            },
            {
                id: 'anime-by-anilist',
                method: 'GET',
                path: '/anime/anilist/{anilistId}',
                title: 'Get anime by AniList ID',
                auth: 'bearer',
                description: 'Primary lookup path when you only have an AniList ID (for example, from an anilist.co page). Returns 404 if AniTrack has not yet synced that anime.',
                params: [
                    { name: 'anilistId', in: 'path', type: 'integer', required: true },
                ],
                example: `curl {BASE}/anime/anilist/101922 \\
  -H "Authorization: Bearer YOUR_TOKEN"`,
            },
            {
                id: 'anime-by-slug',
                method: 'GET',
                path: '/anime/{slug}',
                title: 'Get anime by slug',
                auth: 'bearer',
                description: 'Full anime detail with genres, studios, external IDs and the next episode (next_airing_episode, null when none is planned). anitrack_rating is the average score on AniTrack with the number of scores, or null until 10 people have scored the title. The lookup by AniList ID returns the same fields.',
                params: [
                    { name: 'slug', in: 'path', type: 'string', required: true },
                ],
                example: `curl {BASE}/anime/demon-slayer-kimetsu-no-yaiba \\
  -H "Authorization: Bearer YOUR_TOKEN"`,
            },
        ],
    },
    {
        id: 'seasons-and-charts',
        title: 'Season, Schedule and Top Lists',
        endpoints: [
            {
                id: 'season',
                method: 'GET',
                path: '/season',
                title: 'Get a season',
                auth: 'bearer',
                description: 'The titles of one season, most popular first. Without year and season you get the current one. The answer also names the seasons before and after it (previous, next).',
                params: [
                    { name: 'year', in: 'query', type: 'integer', notes: 'From 1940 to two years from now' },
                    { name: 'season', in: 'query', type: 'string', notes: 'WINTER, SPRING, SUMMER or FALL' },
                    ...PAGING,
                ],
                example: `curl "{BASE}/season?year=2026&season=FALL" \\
  -H "Authorization: Bearer YOUR_TOKEN"`,
            },
            {
                id: 'schedule',
                method: 'GET',
                path: '/schedule',
                title: 'Get the airing schedule',
                auth: 'bearer',
                description: 'Episodes that air in one week, in order of time. The week runs from Monday to Monday in the time zone of your account, which is in the answer (timezone, from, until).',
                params: [
                    { name: 'week', in: 'query', type: 'integer', notes: '0 for this week (default), 1 for next week' },
                    { name: 'my_list', in: 'query', type: 'boolean', notes: '1 for only the titles on your list' },
                    { name: 'page', in: 'query', type: 'integer', notes: 'Page number, from 1' },
                    { name: 'per_page', in: 'query', type: 'integer', notes: '1–200, default 100' },
                ],
                example: `curl "{BASE}/schedule?week=1&my_list=1" \\
  -H "Authorization: Bearer YOUR_TOKEN"`,
            },
            {
                id: 'top-rated',
                method: 'GET',
                path: '/top/rated',
                title: 'Get the 100 best rated titles',
                auth: 'bearer',
                description: 'In the order of the Top Anime page. The order follows bayesian_score.',
                params: [
                    ...PAGING,
                ],
                example: `curl "{BASE}/top/rated?per_page=10" \\
  -H "Authorization: Bearer YOUR_TOKEN"`,
            },
            {
                id: 'top-popular',
                method: 'GET',
                path: '/top/popular',
                title: 'Get the 100 most popular titles',
                auth: 'bearer',
                description: 'In the order of the Most Popular page.',
                params: [
                    ...PAGING,
                ],
                example: `curl "{BASE}/top/popular?per_page=10" \\
  -H "Authorization: Bearer YOUR_TOKEN"`,
            },
        ],
    },
    {
        id: 'studios-and-people',
        title: 'Studios and Voice Actors',
        endpoints: [
            {
                id: 'studios',
                method: 'GET',
                path: '/studios',
                title: 'Find a studio',
                auth: 'bearer',
                description: 'Studios and producers, the ones with the most titles first. is_animation_studio is false for a producer.',
                params: [
                    { name: 'search', in: 'query', type: 'string', notes: 'Words from the name' },
                    ...PAGING,
                ],
                example: `curl "{BASE}/studios?search=bones" \\
  -H "Authorization: Bearer YOUR_TOKEN"`,
            },
            {
                id: 'studio',
                method: 'GET',
                path: '/studios/{slug}',
                title: 'Get a studio with its titles',
                auth: 'bearer',
                description: 'The studio, and its titles under anime, most popular first. Paging applies to the titles.',
                params: [
                    { name: 'slug', in: 'path', type: 'string', required: true },
                    ...PAGING,
                ],
                example: `curl "{BASE}/studios/bones" \\
  -H "Authorization: Bearer YOUR_TOKEN"`,
            },
            {
                id: 'people',
                method: 'GET',
                path: '/people',
                title: 'Find a voice actor',
                auth: 'bearer',
                description: 'Voice actors, the ones with the most roles first.',
                params: [
                    { name: 'search', in: 'query', type: 'string', notes: 'Words from the name, in any order' },
                    ...PAGING,
                ],
                example: `curl "{BASE}/people?search=kana+hanazawa" \\
  -H "Authorization: Bearer YOUR_TOKEN"`,
            },
            {
                id: 'person',
                method: 'GET',
                path: '/people/{slug}',
                title: 'Get a voice actor with their roles',
                auth: 'bearer',
                description: 'The person, and under roles the anime, the character and the language of each role. Paging applies to the roles.',
                params: [
                    { name: 'slug', in: 'path', type: 'string', required: true },
                    ...PAGING,
                ],
                example: `curl "{BASE}/people/kana-hanazawa" \\
  -H "Authorization: Bearer YOUR_TOKEN"`,
            },
        ],
    },
    {
        id: 'list',
        title: 'User List',
        endpoints: [
            {
                id: 'list-index',
                method: 'GET',
                path: '/list',
                title: 'Get your list',
                auth: 'bearer',
                description: 'Returns the list entries belonging to the token owner, most-recently-updated first: all of them, or one page when page or per_page is given (the response then has meta.current_page, meta.last_page and meta.per_page; total is the whole list).',
                params: [
                    {
                        name: 'status',
                        in: 'query',
                        type: 'string',
                        notes: `One of ${LIST_STATUSES.join(', ')}`,
                    },
                    {
                        name: 'page',
                        in: 'query',
                        type: 'integer',
                        notes: 'Page number, from 1',
                    },
                    {
                        name: 'per_page',
                        in: 'query',
                        type: 'integer',
                        notes: 'Entries per page, 1 to 500 (default 100)',
                    },
                ],
                example: `curl "{BASE}/list?status=watching" \\
  -H "Authorization: Bearer YOUR_TOKEN"`,
            },
            {
                id: 'list-show-anime',
                method: 'GET',
                path: '/list/anime/{animeId}',
                title: 'Check if an anime is on your list',
                auth: 'bearer',
                description: 'Returns the list entry for the given anime, or 404 if the user has not added it.',
                params: [
                    { name: 'animeId', in: 'path', type: 'integer', required: true },
                ],
                example: `curl {BASE}/list/anime/1234 \\
  -H "Authorization: Bearer YOUR_TOKEN"`,
            },
            {
                id: 'list-store',
                method: 'POST',
                path: '/list',
                title: 'Add an anime to your list',
                auth: 'bearer',
                description: 'Scores are whole numbers from 0 to 10; 0 means no score. Progress is auto-completed when it reaches the anime\'s episode count.',
                params: [
                    { name: 'anime_id', in: 'body', type: 'integer', required: true },
                    { name: 'status', in: 'body', type: 'string', required: true, notes: LIST_STATUSES.join(' | ') },
                    { name: 'score', in: 'body', type: 'integer', notes: '0–10' },
                    { name: 'progress', in: 'body', type: 'integer' },
                    { name: 'started_at', in: 'body', type: 'date' },
                    { name: 'completed_at', in: 'body', type: 'date' },
                    { name: 'notes', in: 'body', type: 'string', notes: 'Max 2000 chars' },
                    { name: 'is_private', in: 'body', type: 'boolean' },
                ],
                example: `curl -X POST {BASE}/list \\
  -H "Authorization: Bearer YOUR_TOKEN" \\
  -H "Content-Type: application/json" \\
  -d '{"anime_id":1234,"status":"watching","progress":3}'`,
            },
            {
                id: 'list-update',
                method: 'PATCH',
                path: '/list/{entryId}',
                title: 'Update a list entry',
                auth: 'bearer',
                description: 'Partial update — send only the fields you want to change.',
                params: [
                    { name: 'entryId', in: 'path', type: 'integer', required: true },
                    { name: 'status', in: 'body', type: 'string' },
                    { name: 'score', in: 'body', type: 'integer', notes: '0–10' },
                    { name: 'progress', in: 'body', type: 'integer' },
                    { name: 'started_at', in: 'body', type: 'date' },
                    { name: 'completed_at', in: 'body', type: 'date' },
                    { name: 'notes', in: 'body', type: 'string', notes: 'Max 2000 chars' },
                    { name: 'is_private', in: 'body', type: 'boolean' },
                    { name: 'is_rewatching', in: 'body', type: 'boolean' },
                    { name: 'rewatch_count', in: 'body', type: 'integer' },
                    { name: 'tags', in: 'body', type: 'string[]' },
                ],
                example: `curl -X PATCH {BASE}/list/987 \\
  -H "Authorization: Bearer YOUR_TOKEN" \\
  -H "Content-Type: application/json" \\
  -d '{"progress":12,"score":8}'`,
            },
            {
                id: 'list-destroy',
                method: 'DELETE',
                path: '/list/{entryId}',
                title: 'Remove a list entry',
                auth: 'bearer',
                description: 'Soft-deletes the entry.',
                params: [
                    { name: 'entryId', in: 'path', type: 'integer', required: true },
                ],
                example: `curl -X DELETE {BASE}/list/987 \\
  -H "Authorization: Bearer YOUR_TOKEN"`,
            },
        ],
    },
    {
        id: 'playlists',
        title: 'Playlists',
        endpoints: [
            {
                id: 'playlists',
                method: 'GET',
                path: '/playlists',
                title: 'Get your playlists',
                auth: 'bearer',
                description: 'Your own playlists, public and private, the newest first.',
                params: [
                    ...PAGING,
                ],
                example: `curl {BASE}/playlists \\
  -H "Authorization: Bearer YOUR_TOKEN"`,
            },
            {
                id: 'playlist',
                method: 'GET',
                path: '/playlists/{slug}',
                title: 'Get a playlist with its titles',
                auth: 'bearer',
                description: 'One of your own, or a public one of somebody else. The titles are under items, in order. A private playlist of somebody else answers 403.',
                params: [
                    { name: 'slug', in: 'path', type: 'string', required: true, notes: 'The last part of the address of the playlist' },
                ],
                example: `curl {BASE}/playlists/cosy-evenings \\
  -H "Authorization: Bearer YOUR_TOKEN"`,
            },
            {
                id: 'playlist-store',
                method: 'POST',
                path: '/playlists',
                title: 'Make a playlist',
                auth: 'bearer',
                description: 'Starts empty, and private unless you say otherwise. The slug is made from the title and stays the same after a rename.',
                params: [
                    { name: 'title', in: 'body', type: 'string', required: true, notes: 'Max 255 chars' },
                    { name: 'description', in: 'body', type: 'string', notes: 'Max 2000 chars' },
                    { name: 'is_public', in: 'body', type: 'boolean', notes: 'Default false' },
                ],
                example: `curl -X POST {BASE}/playlists \\
  -H "Authorization: Bearer YOUR_TOKEN" \\
  -H "Content-Type: application/json" \\
  -d '{"title":"Cosy evenings","is_public":true}'`,
            },
            {
                id: 'playlist-update',
                method: 'PATCH',
                path: '/playlists/{playlistId}',
                title: 'Change a playlist',
                auth: 'bearer',
                description: 'Partial update: send only the fields you want to change.',
                params: [
                    { name: 'playlistId', in: 'path', type: 'integer', required: true },
                    { name: 'title', in: 'body', type: 'string', notes: 'Max 255 chars' },
                    { name: 'description', in: 'body', type: 'string', notes: 'Max 2000 chars' },
                    { name: 'is_public', in: 'body', type: 'boolean' },
                ],
                example: `curl -X PATCH {BASE}/playlists/42 \\
  -H "Authorization: Bearer YOUR_TOKEN" \\
  -H "Content-Type: application/json" \\
  -d '{"title":"Rainy evenings"}'`,
            },
            {
                id: 'playlist-destroy',
                method: 'DELETE',
                path: '/playlists/{playlistId}',
                title: 'Delete a playlist',
                auth: 'bearer',
                description: 'Deletes the playlist. The titles stay on your list.',
                params: [
                    { name: 'playlistId', in: 'path', type: 'integer', required: true },
                ],
                example: `curl -X DELETE {BASE}/playlists/42 \\
  -H "Authorization: Bearer YOUR_TOKEN"`,
            },
            {
                id: 'playlist-item-store',
                method: 'POST',
                path: '/playlists/{playlistId}/items',
                title: 'Add a title to a playlist',
                auth: 'bearer',
                description: 'Adds at the end, or at the place you give. A title can be in a playlist once; a second time answers 422.',
                params: [
                    { name: 'playlistId', in: 'path', type: 'integer', required: true },
                    { name: 'anime_id', in: 'body', type: 'integer', required: true },
                    { name: 'note', in: 'body', type: 'string', notes: 'Max 500 chars' },
                    { name: 'is_optional', in: 'body', type: 'boolean', notes: 'Marks the title as optional' },
                    { name: 'position', in: 'body', type: 'integer', notes: 'From 1' },
                ],
                example: `curl -X POST {BASE}/playlists/42/items \\
  -H "Authorization: Bearer YOUR_TOKEN" \\
  -H "Content-Type: application/json" \\
  -d '{"anime_id":1234,"note":"Start here"}'`,
            },
            {
                id: 'playlist-item-update',
                method: 'PATCH',
                path: '/playlists/{playlistId}/items/{itemId}',
                title: 'Change the note of a title',
                auth: 'bearer',
                description: 'Changes the note or the optional mark.',
                params: [
                    { name: 'playlistId', in: 'path', type: 'integer', required: true },
                    { name: 'itemId', in: 'path', type: 'integer', required: true, notes: 'The id of the item, not of the anime' },
                    { name: 'note', in: 'body', type: 'string', notes: 'Max 500 chars' },
                    { name: 'is_optional', in: 'body', type: 'boolean' },
                ],
                example: `curl -X PATCH {BASE}/playlists/42/items/567 \\
  -H "Authorization: Bearer YOUR_TOKEN" \\
  -H "Content-Type: application/json" \\
  -d '{"is_optional":true}'`,
            },
            {
                id: 'playlist-item-destroy',
                method: 'DELETE',
                path: '/playlists/{playlistId}/items/{itemId}',
                title: 'Remove a title from a playlist',
                auth: 'bearer',
                description: 'Takes the title out of the playlist.',
                params: [
                    { name: 'playlistId', in: 'path', type: 'integer', required: true },
                    { name: 'itemId', in: 'path', type: 'integer', required: true, notes: 'The id of the item, not of the anime' },
                ],
                example: `curl -X DELETE {BASE}/playlists/42/items/567 \\
  -H "Authorization: Bearer YOUR_TOKEN"`,
            },
            {
                id: 'playlist-reorder',
                method: 'PATCH',
                path: '/playlists/{playlistId}/reorder',
                title: 'Change the order',
                auth: 'bearer',
                description: 'Send the ids of all the items, in the new order. Leaving one out answers 422.',
                params: [
                    { name: 'playlistId', in: 'path', type: 'integer', required: true },
                    { name: 'item_ids', in: 'body', type: 'integer[]', required: true },
                ],
                example: `curl -X PATCH {BASE}/playlists/42/reorder \\
  -H "Authorization: Bearer YOUR_TOKEN" \\
  -H "Content-Type: application/json" \\
  -d '{"item_ids":[569,567,568]}'`,
            },
        ],
    },
]

const tocSections = computed(() => [
    { id: 'overview', title: 'Overview' },
    { id: 'authentication', title: 'Getting a Token' },
    { id: 'making-requests', title: 'Making Requests' },
    { id: 'pages', title: 'Pages' },
    { id: 'rate-limits', title: 'Rate Limits' },
    { id: 'errors', title: 'Errors' },
    { id: 'versioning', title: 'Versioning' },
    ...sections.map(s => ({ id: s.id, title: s.title })),
])

function renderExample(ex: string): string {
    return ex.replace(/\{BASE\}/g, props.apiBaseUrl)
}

const copiedId = ref<string | null>(null)

async function copy(text: string, id: string) {
    try {
        await navigator.clipboard.writeText(text)
        copiedId.value = id
        setTimeout(() => {
            if (copiedId.value === id) copiedId.value = null
        }, 1500)
    } catch {
        // Clipboard might be blocked — fail silently.
    }
}

const methodBadge: Record<Endpoint['method'], string> = {
    GET: 'bg-emerald-900/50 text-emerald-300 border-emerald-700',
    POST: 'bg-sky-900/50 text-sky-300 border-sky-700',
    PATCH: 'bg-amber-900/50 text-amber-300 border-amber-700',
    DELETE: 'bg-rose-900/50 text-rose-300 border-rose-700',
}
</script>

<template>
    <Head title="Developers">
        <meta name="description" content="AniTrack public API documentation for third-party integrations." />
        <link rel="canonical" :href="route('developers')" />
    </Head>

    <div class="grid grid-cols-1 gap-8 lg:grid-cols-[16rem_1fr]">
        <!-- Sidebar -->
        <aside class="hidden lg:block">
            <nav class="sticky top-6 space-y-1 text-sm">
                <p class="mb-2 text-xs font-semibold uppercase tracking-wider text-gray-500">
                    On this page
                </p>
                <a
                    v-for="item in tocSections"
                    :key="item.id"
                    :href="`#${item.id}`"
                    class="block rounded px-2 py-1 text-gray-400 transition hover:bg-gray-900 hover:text-gray-100"
                >
                    {{ item.title }}
                </a>
            </nav>
        </aside>

        <!-- Content -->
        <div class="min-w-0 space-y-12 [&_ol]:max-w-prose [&_p]:max-w-prose">
            <header>
                <PageHeader title="Developers">AniTrack API</PageHeader>
                <p class="mt-3 max-w-2xl text-gray-400">
                    The AniTrack public API lets third-party integrations read and manage your
                    list on your behalf, and look things up in the catalogue. All endpoints are versioned and served from
                    <code class="rounded bg-gray-900 px-1.5 py-0.5 text-primary-300">{{ apiBaseUrl }}</code>.
                </p>
            </header>

            <!-- Overview -->
            <section id="overview" class="space-y-3 scroll-mt-6">
                <h2 class="text-xl font-semibold">Overview</h2>
                <p class="text-gray-400 leading-relaxed">
                    The API uses JSON request/response bodies, bearer-token authentication, and
                    conventional HTTP status codes. Every authenticated endpoint acts as the token's
                    owner — there are no "admin" or "impersonation" flows.
                </p>
            </section>

            <!-- Getting a token -->
            <section id="authentication" class="space-y-3 scroll-mt-6">
                <h2 class="text-xl font-semibold">Getting a Token</h2>
                <p class="text-gray-400 leading-relaxed">
                    You can mint a token in two ways:
                </p>
                <ol class="ml-6 list-decimal space-y-2 text-gray-400">
                    <li>
                        From the <Link :href="route('settings')" class="text-primary-400 underline hover:text-primary-300">Settings page</Link>
                        → <strong>API Tokens</strong> — recommended for personal integrations. The
                        plain-text token is shown once; copy it immediately.
                    </li>
                    <li>
                        By calling <code class="rounded bg-gray-900 px-1.5 py-0.5 text-primary-300">POST /auth/token</code>
                        with a user's email + password — suitable for clients that need a
                        sign-in flow.
                    </li>
                </ol>
                <p class="text-gray-400 leading-relaxed">
                    A token has one or both of these abilities: <code>list:read</code> to look at the list and the
                    playlists, and <code>list:write</code> to change them. The catalogue and
                    <code>GET /user</code> need neither. A token ends after 12 months, or after 180 days without
                    use. Tokens made before January 2027 can do both and have no fixed end.
                </p>
                <div class="rounded-lg border border-amber-800/50 bg-amber-950/30 p-3 text-sm text-amber-200">
                    Treat tokens like passwords. Anyone with a token can do with that user's list what the
                    token allows. Revoke unused tokens from the settings page.
                </div>
            </section>

            <!-- Making requests -->
            <section id="making-requests" class="space-y-3 scroll-mt-6">
                <h2 class="text-xl font-semibold">Making Requests</h2>
                <p class="text-gray-400 leading-relaxed">
                    Pass the token on every request in the <code class="rounded bg-gray-900 px-1.5 py-0.5 text-primary-300">Authorization</code>
                    header:
                </p>
                <CodeBlock label="Request headers" :code="REQUEST_HEADERS" />
                <p class="text-gray-400 leading-relaxed">
                    All dates are ISO-8601 (UTC). List scores are whole numbers from 0 to
                    10; 0 means no score.
                </p>
            </section>

            <!-- Pages -->
            <section id="pages" class="space-y-3 scroll-mt-6">
                <h2 class="text-xl font-semibold">Pages</h2>
                <p class="text-gray-400 leading-relaxed">
                    Lists come one page at a time. <code>total</code> counts every page together, and
                    a page past the last one is empty. Hidden and adult titles are left out of these
                    lists, as on the site.
                </p>
                <CodeBlock label="A page of a list" :code="PAGE_EXAMPLE" />
            </section>

            <!-- Rate limits -->
            <section id="rate-limits" class="space-y-3 scroll-mt-6">
                <h2 class="text-xl font-semibold">Rate Limits</h2>
                <p class="text-gray-400 leading-relaxed">
                    Authenticated endpoints are capped at <strong>60 requests / minute</strong> per
                    account. The token-issuance endpoint is capped at
                    <strong>5 requests / minute</strong> per IP to deter credential stuffing. Exceeding these limits returns <code class="rounded bg-gray-900 px-1.5 py-0.5">429 Too Many Requests</code>.
                </p>
            </section>

            <!-- Errors -->
            <section id="errors" class="space-y-3 scroll-mt-6">
                <h2 class="text-xl font-semibold">Errors</h2>
                <p class="text-gray-400 leading-relaxed">
                    Errors are returned as JSON with a <code class="rounded bg-gray-900 px-1.5 py-0.5 text-primary-300">message</code>
                    field and, for validation failures, an <code class="rounded bg-gray-900 px-1.5 py-0.5 text-primary-300">errors</code>
                    object keyed by field name.
                </p>
                <CodeBlock label="An error answer" :code="ERROR_EXAMPLE" />
                <p class="text-sm text-gray-500">
                    Common codes: <code>401</code> missing / invalid token, <code>403</code> feature
                    not enabled for this account, or the token lacks the ability, <code>404</code> resource not found, <code>422</code>
                    validation failed, <code>429</code> rate-limited.
                </p>
            </section>

            <!-- Versioning -->
            <section id="versioning" class="space-y-3 scroll-mt-6">
                <h2 class="text-xl font-semibold">Versioning</h2>
                <p class="text-gray-400 leading-relaxed">
                    Endpoints live under <code class="rounded bg-gray-900 px-1.5 py-0.5 text-primary-300">/api/v1</code>.
                    Breaking changes will ship under a new major version; within <code>v1</code> we
                    will only add fields, never remove or rename them.
                </p>
            </section>

            <!-- Endpoint reference -->
            <section
                v-for="group in sections"
                :id="group.id"
                :key="group.id"
                class="space-y-4 scroll-mt-6"
            >
                <h2 class="text-xl font-semibold">{{ group.title }}</h2>
                <article
                    v-for="endpoint in group.endpoints"
                    :id="endpoint.id"
                    :key="endpoint.id"
                    class="space-y-3 rounded-xl border border-gray-800 bg-gray-900/40 p-5 scroll-mt-6"
                >
                    <header class="space-y-2">
                        <h3 class="text-base font-semibold text-gray-100">
                            {{ endpoint.title }}
                        </h3>
                        <div class="flex flex-wrap items-center gap-2">
                            <span
                                class="inline-flex items-center rounded border px-2 py-0.5 text-xs font-mono font-semibold"
                                :class="methodBadge[endpoint.method]"
                            >
                                {{ endpoint.method }}
                            </span>
                            <code class="min-w-0 font-mono text-sm wrap-anywhere text-gray-300">{{ endpoint.path }}</code>
                            <span
                                v-if="endpoint.auth === 'bearer'"
                                class="rounded bg-gray-800 px-2 py-0.5 text-xs text-gray-400"
                            >
                                Requires bearer token
                            </span>
                            <span
                                v-else-if="endpoint.auth === 'credentials'"
                                class="rounded bg-gray-800 px-2 py-0.5 text-xs text-gray-400"
                            >
                                Requires email + password
                            </span>
                        </div>
                    </header>

                    <p class="text-sm text-gray-400 leading-relaxed">
                        {{ endpoint.description }}
                    </p>

                    <div v-if="endpoint.params && endpoint.params.length > 0">
                        <p class="mb-2 text-xs font-semibold uppercase tracking-wider text-gray-500">
                            Parameters
                        </p>
                        <div
                            tabindex="0"
                            role="region"
                            :aria-label="`Parameters: ${endpoint.title}`"
                            class="overflow-x-auto focus-visible:outline focus-visible:outline-control-accent-text"
                        >
                            <table class="w-full min-w-md text-left text-sm">
                                <thead class="text-xs uppercase text-gray-500">
                                    <tr>
                                        <th class="pb-2 pr-3 font-medium">Name</th>
                                        <th class="pb-2 pr-3 font-medium">In</th>
                                        <th class="pb-2 pr-3 font-medium">Type</th>
                                        <th class="pb-2 font-medium">Notes</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-800">
                                    <tr v-for="p in endpoint.params" :key="p.name">
                                        <td class="py-2 pr-3">
                                            <code class="font-mono text-primary-300">{{ p.name }}</code>
                                            <span v-if="p.required" class="ml-1 text-rose-400">*</span>
                                        </td>
                                        <td class="py-2 pr-3 text-gray-500">{{ p.in }}</td>
                                        <td class="py-2 pr-3 text-gray-400">{{ p.type }}</td>
                                        <td class="py-2 text-gray-500">{{ p.notes ?? '' }}</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <CodeBlock
                        label="Example"
                        :code="renderExample(endpoint.example)"
                        copyable
                        :copied="copiedId === endpoint.id"
                        @copy="copy(renderExample(endpoint.example), endpoint.id)"
                    />
                </article>
            </section>
        </div>
    </div>
</template>
