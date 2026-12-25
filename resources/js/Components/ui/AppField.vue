<script setup lang="ts">
import { computed } from 'vue'

// Card 6687: a label, one control and its hint and error, tied together. Bind `field` to the
// control: `<AppInputText v-bind="field" v-model="..." />`. The error also marks the control
// as invalid, which is what focusFirstError() (useFormErrors.ts) looks for.
const props = defineProps<{
    id: string
    label: string
    error?: string
    hint?: string
}>()

const field = computed(() => ({
    id: props.id,
    invalid: !!props.error,
    'aria-describedby': [props.hint ? `${props.id}-hint` : '', props.error ? `${props.id}-error` : '']
        .filter(Boolean)
        .join(' ') || undefined,
}))
</script>

<template>
    <div>
        <label :for="id" class="block text-sm text-gray-400 mb-1">{{ label }}</label>
        <slot :field="field" />
        <p v-if="hint" :id="`${id}-hint`" class="text-gray-400 text-xs mt-1">{{ hint }}</p>
        <p v-if="error" :id="`${id}-error`" class="text-red-400 text-sm mt-1">{{ error }}</p>
    </div>
</template>
