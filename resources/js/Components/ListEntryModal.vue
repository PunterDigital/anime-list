<script setup lang="ts">
import { computed, nextTick, ref, useId } from 'vue'
import { useToast } from '@/composables/useToast'
import { useListMutations } from '@/composables/useListMutations'
import { isHttpError } from '@/lib/http'
import type { AnimeCard, ListEntryResource, ListStatus } from '@/types'
import { LIST_STATUS_LABELS, LIST_STATUSES } from '@/types'
import AppDialog from '@/Components/ui/AppDialog.vue'
import AppSelect from '@/Components/ui/AppSelect.vue'
import AppSlider from '@/Components/ui/AppSlider.vue'
import AppInputText from '@/Components/ui/AppInputText.vue'
import AppTextarea from '@/Components/ui/AppTextarea.vue'
import AppButton from '@/Components/ui/AppButton.vue'

const props = defineProps<{
    anime: Pick<AnimeCard, 'id' | 'title_english' | 'title_romaji' | 'episodes'>
    entry: ListEntryResource | null
}>()

const emit = defineEmits<{
    close: []
    saved: [entry: ListEntryResource]
    deleted: []
}>()

const visible = ref(true)

const statusOptions = LIST_STATUSES.map(value => ({ value, label: LIST_STATUS_LABELS[value] }))

const status = ref<ListStatus>(props.entry?.status ?? 'plan_to_watch')
const displayScore = ref<number>(props.entry?.display_score ?? 0)
const progress = ref<number | ''>(props.entry?.progress ?? 0)
const startedAt = ref<string>(props.entry?.started_at ?? '')
const completedAt = ref<string>(props.entry?.completed_at ?? '')
const notes = ref<string>(props.entry?.notes ?? '')
const showNotes = ref(!!props.entry?.notes)

const fieldId = useId()
const errors = ref<Record<string, string[]>>({})

// Card 6673: typed text isn't thrown away without asking.
const fields = () => JSON.stringify([status.value, displayScore.value, progress.value, startedAt.value, completedAt.value, notes.value])
const untouched = fields()
const asking = ref(false)
const keepEditing = ref<InstanceType<typeof AppButton> | null>(null)

const toast = useToast()
const { storeMutation, updateMutation, destroyMutation } = useListMutations()

const saving = computed(() => storeMutation.isPending.value || updateMutation.isPending.value)
const removing = destroyMutation.isPending

function save() {
    if (removing.value) return
    const score = displayScore.value > 0 ? displayScore.value : null
    const payload = {
        status: status.value,
        score,
        // An empty box means none.
        progress: progress.value === '' ? 0 : progress.value,
        started_at: startedAt.value || null,
        completed_at: completedAt.value || null,
        notes: notes.value || null,
    }

    errors.value = {}
    const onError = (error: unknown) => {
        // The server says which field is wrong and why (card 6677).
        if (isHttpError(error) && error.response.status === 422 && error.response.data?.errors) {
            errors.value = error.response.data.errors
            return
        }
        toast.add({
            severity: 'error',
            summary: 'Error',
            detail: 'Failed to save. Please try again.',
            life: 4000,
        })
    }

    if (props.entry) {
        updateMutation.mutate(
            { id: props.entry.id, ...payload },
            { onSuccess: (data) => emit('saved', data), onError },
        )
    } else {
        storeMutation.mutate(
            { anime_id: props.anime.id!, ...payload },
            { onSuccess: (data) => emit('saved', data), onError },
        )
    }
}

function remove() {
    if (!props.entry || saving.value) return
    destroyMutation.mutate(props.entry, {
        onSuccess: () => emit('deleted'),
        onError: () => {
            toast.add({
                severity: 'error',
                summary: 'Error',
                detail: 'Failed to remove. Please try again.',
                life: 4000,
            })
        },
    })
}

async function close() {
    if (fields() !== untouched && !saving.value && !removing.value) {
        asking.value = !asking.value
        await nextTick()
        if (asking.value) keepEditing.value?.$el.focus()
        return
    }
    discard()
}

function discard() {
    visible.value = false
    emit('close')
}

const displayTitle = computed(() => props.anime.title_english || props.anime.title_romaji)
</script>

<template>
    <AppDialog
        :visible="visible"
        :header="entry ? 'Edit Entry' : 'Add to List'"
        class="w-full max-w-lg"
        @update:visible="(v) => { if (!v) close() }"
    >
        <div class="space-y-4">
            <p class="text-sm text-gray-400">{{ displayTitle }}</p>

            <div>
                <label :for="`${fieldId}-status`" class="block text-sm text-gray-400 mb-1">Status</label>
                <AppSelect
                    :id="`${fieldId}-status`"
                    v-model="status"
                    aria-label="Status"
                    :options="statusOptions"
                    option-label="label"
                    option-value="value"
                    class="w-full"
                />
            </div>

            <div>
                <!-- Not a <label>: a phone gives it the taps just above the slider (card 6686). -->
                <div class="block text-sm text-gray-400 mb-1">
                    Score: {{ displayScore > 0 ? displayScore : 'none' }}
                </div>
                <AppSlider
                    v-model="displayScore"
                    aria-label="Score"
                    :aria-valuetext="displayScore > 0 ? `${displayScore} of 10` : 'No score'"
                    :min="0"
                    :max="10"
                    :step="1"
                    class="w-full"
                />
            </div>

            <div>
                <label :for="`${fieldId}-progress`" class="block text-sm text-gray-400 mb-1">
                    Progress
                </label>
                <div class="flex items-center gap-2">
                    <AppInputText
                        :id="`${fieldId}-progress`"
                        v-model.number="progress"
                        type="number"
                        inputmode="numeric"
                        min="0"
                        :max="anime.episodes ?? undefined"
                        :invalid="!!errors.progress"
                        :aria-describedby="errors.progress ? `${fieldId}-progress-error` : undefined"
                        class="w-24"
                    />
                    <span class="text-gray-500">/ {{ anime.episodes ?? '?' }}</span>
                </div>
                <p v-if="errors.progress" :id="`${fieldId}-progress-error`" role="alert" class="mt-1 text-sm text-red-400">
                    {{ errors.progress[0] }}
                </p>
            </div>

            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label :for="`${fieldId}-started`" class="block text-sm text-gray-400 mb-1">Start Date</label>
                    <AppInputText
                        :id="`${fieldId}-started`"
                        v-model="startedAt"
                        type="date"
                        class="w-full"
                    />
                </div>
                <div>
                    <label :for="`${fieldId}-completed`" class="block text-sm text-gray-400 mb-1">Finish Date</label>
                    <AppInputText
                        :id="`${fieldId}-completed`"
                        v-model="completedAt"
                        type="date"
                        class="w-full"
                        :invalid="!!errors.completed_at"
                    />
                </div>
            </div>
            <p v-for="field in ['started_at', 'completed_at', 'status', 'score', 'notes', 'anime_id'].filter(name => errors[name])" :key="field" role="alert" class="text-sm text-red-400">
                {{ errors[field][0] }}
            </p>

            <div>
                <button
                    v-if="!showNotes"
                    class="min-h-10 text-sm text-gray-400 hover:text-gray-200 transition"
                    @click="showNotes = true"
                >
                    + Add Notes
                </button>
                <div v-else>
                    <label :for="`${fieldId}-notes`" class="block text-sm text-gray-400 mb-1">Notes</label>
                    <AppTextarea :id="`${fieldId}-notes`" v-model="notes" rows="2" class="w-full" />
                </div>
            </div>
        </div>

        <template #footer>
            <div v-if="asking" class="flex w-full flex-wrap items-center justify-between gap-2">
                <p role="alert" class="text-sm">Your changes aren't saved.</p>
                <div class="flex gap-2">
                    <AppButton label="Discard" severity="danger" text @click="discard" />
                    <AppButton ref="keepEditing" label="Keep editing" @click="close" />
                </div>
            </div>
            <div v-else class="flex items-center justify-between w-full">
                <AppButton
                    v-if="entry"
                    label="Remove"
                    severity="danger"
                    text
                    size="small"
                    :loading="removing"
                    :disabled="saving"
                    @click="remove"
                />
                <span v-else />
                <div class="flex gap-2">
                    <AppButton label="Cancel" severity="secondary" text @click="close" />
                    <AppButton label="Save" :loading="saving" :disabled="removing" @click="save" />
                </div>
            </div>
        </template>
    </AppDialog>
</template>
