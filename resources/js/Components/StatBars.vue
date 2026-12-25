<script setup lang="ts">
import { computed } from 'vue'

// Card 7037: one bar a row, each with its number, so nothing depends on the bar alone.
const props = defineProps<{
    title: string
    rows: { label: string, value: number, href?: string }[]
    /** Short labels, like the scores 1 to 10. */
    narrow?: boolean
}>()

const most = computed(() => Math.max(1, ...props.rows.map((row) => row.value)))
</script>

<template>
    <section class="rounded-xl border border-gray-800 bg-gray-900 p-6">
        <h2 class="mb-4 text-lg font-semibold text-gray-100">{{ title }}</h2>
        <ul class="space-y-2">
            <li v-for="row in rows" :key="row.label" class="flex items-center gap-3 text-sm">
                <span class="shrink-0" :class="narrow ? 'w-6 text-right text-gray-300' : 'w-28 text-gray-300'">
                    <Link v-if="row.href" :href="row.href" class="text-primary-400 hover:text-primary-300">{{ row.label }}</Link>
                    <template v-else>{{ row.label }}</template>
                </span>
                <span class="h-3 min-w-0 flex-1" aria-hidden="true">
                    <span v-if="row.value" class="block h-full min-w-1 rounded-r bg-primary-500" :style="{ width: `${(row.value / most) * 100}%` }" />
                </span>
                <span class="w-14 shrink-0 text-right text-gray-100 tabular-nums">{{ row.value.toLocaleString('en-US') }}</span>
            </li>
        </ul>
    </section>
</template>
