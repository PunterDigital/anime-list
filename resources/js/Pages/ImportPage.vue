<script setup lang="ts">
import AppLayout from '@/Layouts/AppLayout.vue'
import PageHeader from '@/Components/PageHeader.vue'
import ImportWizard from '@/Components/ImportWizard.vue'
import type { ImportStatus } from '@/types'

defineOptions({ layout: AppLayout })

// An import that is still going, or that ended while the visitor was away (card 6678).
defineProps<{ running: ImportStatus | null }>()
</script>

<template>
    <Head title="Import from MAL" />
    <div class="mx-auto max-w-2xl">
        <PageHeader title="Import from MyAnimeList" class="mb-6" />
        <ImportWizard :running="running" />
    </div>
</template>
