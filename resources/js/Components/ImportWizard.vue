<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref } from 'vue'
import { router } from '@inertiajs/vue3'
import { http, isHttpError } from '@/lib/http'
import type { MalPreviewEntry, MalPreviewState, ImportResult, ImportStatus } from '@/types'
import { LIST_STATUS_LABELS } from '@/types'
import { useRenderLimit } from '@/composables/useRenderLimit'
import AppButton from '@/Components/ui/AppButton.vue'
import AppProgressBar from '@/Components/ui/AppProgressBar.vue'
import ImportTitleList from '@/Components/ImportTitleList.vue'

const props = defineProps<{ running: ImportStatus | null }>()

type Step = 'upload' | 'preview' | 'processing' | 'done'

const step = ref<Step>('upload')
const preview = ref<MalPreviewEntry[]>([])
const counts = ref<Record<MalPreviewState, number>>({ new: 0, on_list: 0, look_up: 0, not_found: 0 })
const token = ref('')
const total = ref(0)
const progress = ref(0)
const fetching = ref(false)
const result = ref<ImportResult | null>(null)
const overwrite = ref(false)
const uploading = ref(false)
const confirming = ref(false)
const error = ref('')

const STATES: { key: MalPreviewState; label: string; badge: string }[] = [
    { key: 'new', label: 'New', badge: 'bg-green-900/50 text-green-300' },
    { key: 'on_list', label: 'Already on your list', badge: 'bg-gray-800 text-gray-300' },
    { key: 'look_up', label: 'To look up', badge: 'bg-blue-900/50 text-blue-300' },
    { key: 'not_found', label: 'Not found', badge: 'bg-red-900/50 text-red-300' },
]
const stateOf = Object.fromEntries(STATES.map((state) => [state.key, state])) as Record<MalPreviewState, typeof STATES[number]>

const stateFilter = ref<MalPreviewState | null>(null)
const rows = computed(() => stateFilter.value ? preview.value.filter((entry) => entry.state === stateFilter.value) : preview.value)
const { visible: visibleRows, remaining, showMore } = useRenderLimit(rows, [stateFilter])

const titles = (n: number) => `${n} ${n === 1 ? 'title' : 'titles'}`

/** How many titles pressing Import would add or change. */
const toImport = computed(() => counts.value.new + counts.value.look_up + (overwrite.value ? counts.value.on_list : 0))

const doneHeading = computed(() => {
    if (!result.value) return ''
    if (result.value.imported > 0) return 'Import complete'
    return result.value.skipped > 0 ? 'Nothing was changed' : 'Nothing could be imported'
})

async function handleUpload(event: Event) {
    const input = event.target as HTMLInputElement
    const file = input.files?.[0]
    if (!file) return

    uploading.value = true
    error.value = ''

    try {
        const formData = new FormData()
        formData.append('file', file)

        const { data } = await http.post<{
            token: string
            entries: MalPreviewEntry[]
            counts: Record<MalPreviewState, number>
            total: number
        }>(route('import.upload'), formData)

        token.value = data.token
        preview.value = data.entries
        counts.value = data.counts
        total.value = data.total
        overwrite.value = false
        stateFilter.value = null
        step.value = 'preview'
    } catch (e: unknown) {
        error.value = isHttpError(e) && e.response.status === 413
            ? 'This file is too large (10 MB at most).'
            : (isHttpError(e) && e.response.data?.message) || "The file couldn't be uploaded. Check your connection and try again."
    } finally {
        uploading.value = false
        // So the same file can be chosen again after an error.
        input.value = ''
    }
}

async function confirmImport() {
    confirming.value = true
    error.value = ''

    try {
        const { data } = await http.post<{ status: string; result?: ImportResult; token?: string }>(
            route('import.confirm'),
            { token: token.value, overwrite_existing: overwrite.value },
        )

        if (data.status === 'done') {
            result.value = data.result ?? null
            step.value = 'done'
        } else {
            follow({ status: 'pending', processed: 0, total: total.value })
        }
    } catch (e: unknown) {
        error.value = (isHttpError(e) && (e.response.data?.error ?? e.response.data?.message))
            || "The import didn't start. Check your connection and try again."
    } finally {
        confirming.value = false
    }
}

// ── A queued import ─────────────────────────────────────────────────────────

const POLL_EVERY = 2000
const POLL_AT_MOST_EVERY = 15000

let pollTimer: ReturnType<typeof setTimeout> | null = null
let failedChecks = 0
const reconnecting = ref(false)

/** Show where the import stands, and ask again in a moment unless it is over. */
function follow(status: ImportStatus) {
    total.value = status.total || total.value
    progress.value = status.processed
    fetching.value = status.status === 'fetching'

    if (status.status === 'done') {
        result.value = status.result ?? null
        step.value = 'done'
        return
    }

    if (status.status === 'failed') {
        error.value = 'The import stopped before the end. What was done so far is on your list; upload the file again to add the rest.'
        step.value = 'upload'
        return
    }

    step.value = 'processing'
    pollTimer = setTimeout(checkStatus, POLL_EVERY)
}

async function checkStatus() {
    try {
        const { data } = await http.get<ImportStatus>(route('import.status'))
        failedChecks = 0
        reconnecting.value = false
        follow(data)
    } catch (e) {
        if (isHttpError(e) && e.response.status === 404) {
            error.value = "We can't tell how far this import is any more. Look at your list to see what was added."
            step.value = 'upload'
            return
        }

        // The import goes on without us, so keep asking, a little less often each time.
        failedChecks += 1
        reconnecting.value = failedChecks > 1
        pollTimer = setTimeout(checkStatus, Math.min(POLL_AT_MOST_EVERY, POLL_EVERY * 2 ** failedChecks))
    }
}

if (props.running) {
    total.value = props.running.total
    progress.value = props.running.processed
    fetching.value = props.running.status === 'fetching'
    result.value = props.running.result ?? null
    step.value = 'processing'
}

onMounted(() => {
    if (props.running) follow(props.running)
})

onUnmounted(() => {
    if (pollTimer) clearTimeout(pollTimer)
})

function reset() {
    step.value = 'upload'
    preview.value = []
    token.value = ''
    total.value = 0
    progress.value = 0
    fetching.value = false
    result.value = null
    error.value = ''
    overwrite.value = false
}
</script>

<template>
    <div class="max-w-2xl mx-auto">
        <!-- Error -->
        <div v-if="error" role="alert" class="mb-4 rounded-lg border border-red-800 bg-red-900/30 px-4 py-3 text-red-300 text-sm">
            {{ error }}
        </div>

        <!-- Step 1: Upload -->
        <div v-if="step === 'upload'" class="bg-gray-900 border border-gray-800 rounded-xl p-8 text-center">
            <h2 class="text-lg font-semibold mb-2">Import from MyAnimeList</h2>
            <p class="text-gray-400 text-sm mb-6">
                Upload your MAL XML export file. You can export your list from
                MyAnimeList under Settings → Import/Export.
            </p>
            <label class="relative inline-flex cursor-pointer items-center gap-2 rounded-lg border border-dashed border-gray-600 px-8 py-6 hover:border-gray-500 transition focus-within:outline-2 focus-within:outline-offset-2 focus-within:outline-primary-400">
                <input
                    type="file"
                    accept=".xml,.gz,.xml.gz"
                    class="sr-only"
                    :disabled="uploading"
                    @change="handleUpload"
                />
                <span class="text-gray-300">
                    {{ uploading ? 'Reading the file…' : 'Choose XML file' }}
                </span>
            </label>
            <p class="mt-4 text-xs text-gray-400">You'll see what is in the file first. Nothing changes until you press Import.</p>
        </div>

        <!-- Step 2: Preview -->
        <div v-else-if="step === 'preview'" class="bg-gray-900 border border-gray-800 rounded-xl p-6 space-y-4">
            <h2 class="text-lg font-semibold">Preview: {{ titles(total) }} in your file</h2>

            <div class="flex flex-wrap gap-2" role="group" aria-label="Show only">
                <template v-for="state in STATES" :key="state.key">
                    <button
                        v-if="counts[state.key] > 0"
                        type="button"
                        class="cursor-pointer rounded-full border px-3 py-1 text-sm transition"
                        :class="stateFilter === state.key ? 'border-primary-400 text-primary-300' : 'border-gray-700 text-gray-300 hover:border-gray-500'"
                        :aria-pressed="stateFilter === state.key"
                        @click="stateFilter = stateFilter === state.key ? null : state.key"
                    >
                        {{ state.label }} <strong>{{ counts[state.key] }}</strong>
                    </button>
                </template>
            </div>
            <p v-if="counts.look_up > 0" class="text-sm text-gray-400">
                {{ titles(counts.look_up) }} not in AniTrack yet. We look {{ counts.look_up === 1 ? 'it' : 'them' }} up during the import and name any we can't find.
            </p>
            <p v-if="counts.not_found > 0" class="text-sm text-gray-400">
                {{ titles(counts.not_found) }} can't be found, because the file has no MyAnimeList number for {{ counts.not_found === 1 ? 'it' : 'them' }}.
            </p>

            <div class="max-h-64 overflow-auto" tabindex="0" role="region" aria-label="Titles in the file">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="text-left text-gray-400 border-b border-gray-800">
                            <th class="py-2 pr-4">Title</th>
                            <th class="py-2 pr-4">Import</th>
                            <th class="py-2 pr-4">Status</th>
                            <th class="py-2 pr-4">Score</th>
                            <th class="py-2">Progress</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="(entry, i) in visibleRows" :key="i" class="border-b border-gray-800/50">
                            <td class="py-1.5 pr-4 text-gray-300">{{ entry.title }}</td>
                            <td class="py-1.5 pr-4">
                                <span class="whitespace-nowrap rounded px-1.5 py-0.5 text-xs" :class="stateOf[entry.state].badge">{{ stateOf[entry.state].label }}</span>
                            </td>
                            <td class="py-1.5 pr-4 whitespace-nowrap text-gray-400">{{ LIST_STATUS_LABELS[entry.status] }}</td>
                            <td class="py-1.5 pr-4 text-gray-400">{{ entry.score > 0 ? entry.score : '-' }}</td>
                            <td class="py-1.5 text-gray-400">{{ entry.progress }}</td>
                        </tr>
                    </tbody>
                </table>
                <button
                    v-if="remaining > 0"
                    type="button"
                    class="cursor-pointer py-2 text-sm text-primary-400 hover:text-primary-300"
                    @click="showMore"
                >
                    Show more ({{ remaining }} left)
                </button>
            </div>

            <div v-if="counts.on_list > 0" class="rounded-lg border border-gray-800 p-3">
                <p class="text-sm text-gray-300">
                    {{ titles(counts.on_list) }} already on your list {{ counts.on_list === 1 ? 'stays as it is' : 'stay as they are' }}, unless you tick this:
                </p>
                <label class="mt-2 flex items-start gap-2 text-sm text-gray-300">
                    <input v-model="overwrite" type="checkbox" class="mt-0.5 size-4 accent-primary-500" aria-describedby="overwrite-help" />
                    Overwrite {{ titles(counts.on_list) }} with what is in the file
                </label>
                <p id="overwrite-help" class="mt-1 pl-6 text-xs" :class="overwrite ? 'text-amber-300' : 'text-gray-400'">
                    Status, episodes, score, dates and notes are replaced, and there is no undo. Where the file has no score, date or note, yours is kept.
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <AppButton label="Cancel" severity="secondary" text @click="reset" />
                <AppButton
                    :label="`Import ${titles(toImport)}`"
                    :loading="confirming"
                    :disabled="toImport === 0"
                    @click="confirmImport"
                />
                <p v-if="toImport === 0" class="text-sm text-gray-400">There is nothing new in this file.</p>
            </div>
        </div>

        <!-- Step 3: Processing -->
        <div v-else-if="step === 'processing'" class="bg-gray-900 border border-gray-800 rounded-xl p-8 text-center space-y-4">
            <h2 class="text-lg font-semibold">{{ fetching ? 'Looking up titles…' : 'Importing…' }}</h2>
            <AppProgressBar v-if="!fetching" aria-label="Import" :value="total > 0 ? Math.round((progress / total) * 100) : 0" />
            <AppProgressBar v-else aria-label="Import" mode="indeterminate" />
            <p class="text-sm text-gray-400">
                {{ fetching ? "Asking AniList about titles we don't have yet" : `${progress} of ${titles(total)} done` }}
            </p>
            <p v-if="reconnecting" role="status" class="text-sm text-amber-300">
                We can't reach AniTrack right now. The import goes on; we keep checking.
            </p>
            <p class="text-sm text-gray-300">You can leave this page. The import goes on, and you'll find it here when you come back.</p>
        </div>

        <!-- Step 4: Done -->
        <div v-else-if="step === 'done' && result" class="bg-gray-900 border border-gray-800 rounded-xl p-8 space-y-4">
            <h2 class="text-lg font-semibold" :class="result.imported > 0 ? 'text-green-400' : 'text-gray-100'">{{ doneHeading }}</h2>
            <dl class="grid grid-cols-2 gap-4 sm:grid-cols-4">
                <div
                    v-for="tile in [
                        { label: 'Added', value: result.imported - result.updated, class: 'text-primary-400' },
                        { label: 'Overwritten', value: result.updated, class: 'text-gray-300' },
                        { label: 'Skipped', value: result.skipped, class: 'text-gray-300' },
                        { label: 'Not found', value: result.not_found.length, class: 'text-red-400' },
                    ]"
                    :key="tile.label"
                    class="flex flex-col-reverse rounded-lg bg-gray-800 p-4 text-center"
                >
                    <dt class="text-xs text-gray-400">{{ tile.label }}</dt>
                    <dd class="text-2xl font-bold" :class="tile.class">{{ tile.value }}</dd>
                </div>
            </dl>

            <ImportTitleList
                v-if="result.skipped_titles.length > 0"
                :summary="`${titles(result.skipped)} skipped: already on your list`"
                :titles="result.skipped_titles.map((title) => ({ title }))"
            />
            <ImportTitleList
                v-if="result.not_found.length > 0"
                :summary="`${titles(result.not_found.length)} could not be found`"
                :titles="result.not_found.map((entry) => ({ title: entry.title, malId: entry.mal_id }))"
            />
            <ImportTitleList
                v-if="result.failed.length > 0"
                :summary="`${titles(result.failed.length)} could not be saved`"
                :titles="result.failed.map((title) => ({ title }))"
            />

            <div class="flex gap-2">
                <AppButton label="Go to My List" @click="router.visit(route('list'))" />
                <AppButton label="Import another file" severity="secondary" text @click="reset" />
            </div>
        </div>
    </div>
</template>
