<script setup lang="ts">
import AppLayout from '@/Layouts/AppLayout.vue'
import ImportWizard from '@/Components/ImportWizard.vue'
import type { ImportStatus } from '@/types'

defineOptions({ layout: AppLayout })

// An import that is still going, or that ended while the visitor was away (card 6678).
defineProps<{ running: ImportStatus | null }>()
</script>

<template>
    <Head title="Import from MAL" />
    <div>
        <h1 class="text-2xl font-bold mb-6">Import from MAL</h1>
        <ImportWizard :running="running" />
    </div>
</template>
