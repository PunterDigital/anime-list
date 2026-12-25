<script setup lang="ts">
import AppButton from '@/Components/ui/AppButton.vue'

// Code that scrolls inside its own box, also with the keyboard. With `copyable` there's a bar
// above it for the Copy button, so the button never lies on the code (card 6694).
defineProps<{ code: string, label: string, copyable?: boolean, copied?: boolean }>()
defineEmits<{ copy: [] }>()
</script>

<template>
    <div class="overflow-hidden rounded-lg border border-gray-800 bg-gray-950">
        <div v-if="copyable" class="flex items-center justify-between border-b border-gray-800 py-1 pl-4 pr-1">
            <span class="text-xs text-gray-400">{{ label }}</span>
            <AppButton size="small" severity="secondary" text :label="copied ? 'Copied' : 'Copy'" @click="$emit('copy')" />
        </div>
        <pre
            tabindex="0"
            role="region"
            :aria-label="label"
            class="overflow-x-auto p-4 text-sm text-gray-300 focus-visible:outline focus-visible:-outline-offset-2 focus-visible:outline-control-accent-text"
        ><code>{{ code }}</code></pre>
    </div>
</template>
