<script setup lang="ts">
// Card 6718: the one title for listing, account and text pages. The line under it goes in the
// default slot, buttons in `actions`, a breadcrumb in `above`.
defineProps<{ title: string }>()
</script>

<template>
    <header class="flex flex-wrap items-end justify-between gap-x-6 gap-y-3">
        <div class="min-w-0">
            <slot name="above" />
            <h1 class="text-2xl font-bold wrap-break-word text-gray-100 md:text-3xl">{{ title }}</h1>
            <div v-if="$slots.default" class="mt-1 text-sm text-gray-400"><slot /></div>
        </div>
        <slot name="actions" />
    </header>
</template>
