<script setup lang="ts">
// Card 6709: the one look for "nothing here". `failed` is for a request that didn't come
// back, so it never reads as "there is nothing". The button shows when `action` is given.
withDefaults(defineProps<{
    title?: string
    text?: string
    action?: string
    failed?: boolean
}>(), { title: undefined, text: undefined, action: undefined })

defineEmits<{ action: [] }>()

const button = 'mt-3 text-sm font-medium text-primary-400 transition hover:text-primary-300'
</script>

<template>
    <div class="px-4 py-12 text-center" :role="failed ? 'alert' : 'status'">
        <p class="font-medium text-gray-300">{{ failed ? "That didn't load" : title }}</p>
        <p v-if="failed || text" class="mt-1 text-sm text-gray-400">{{ failed ? 'Check your connection.' : text }}</p>
        <button v-if="failed || action" type="button" :class="button" @click="$emit('action')">{{ failed ? 'Try again' : action }}</button>
    </div>
</template>
