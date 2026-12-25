<script setup lang="ts">
import { useId } from 'vue'
import type { FilterOption } from '@/types/anime'

// Card 6682: a filter with more than one value. Plain toggle buttons, so it works with a
// keyboard and a thumb, and what is on can be seen without opening anything.
const props = defineProps<{
    label: string
    /** Which rule applies: "any of these" or "all of these". */
    hint: string
    options: FilterOption[]
    /** The option's field that goes in the address. */
    value: 'id' | 'name'
}>()

const model = defineModel<(string | number)[]>({ required: true })
const id = useId()

function toggle(value: string | number) {
    model.value = model.value.includes(value) ? model.value.filter((other) => other !== value) : [...model.value, value]
}
</script>

<template>
    <div role="group" :aria-labelledby="id">
        <p :id="id" class="mb-1.5 text-xs font-medium uppercase tracking-wider text-gray-400">
            {{ label }} <span class="font-normal normal-case tracking-normal">({{ hint }})</span>
        </p>
        <div class="flex flex-wrap gap-1.5">
            <button
                v-for="option in options"
                :key="option.id"
                type="button"
                :aria-pressed="model.includes(option[props.value])"
                class="rounded-full border px-3 py-1.5 text-xs transition"
                :class="model.includes(option[props.value]) ? 'border-primary-400 bg-primary-500/10 text-primary-300' : 'border-gray-700 text-gray-300 hover:border-gray-600'"
                @click="toggle(option[props.value])"
            >
                {{ option.name }}
            </button>
            <p v-if="!options.length" class="text-sm text-gray-400"><slot /></p>
        </div>
    </div>
</template>
