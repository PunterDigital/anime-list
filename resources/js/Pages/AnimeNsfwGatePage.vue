<script setup lang="ts">
import AppLayout from '@/Layouts/AppLayout.vue'
import AppButton from '@/Components/ui/AppButton.vue'

defineOptions({ layout: AppLayout })

// Card 4198: a title an admin marked NSFW, opened while signed out.
defineProps<{
    slug: string
}>()
</script>

<template>
    <Head title="Sign in to view">
        <meta name="robots" content="noindex,nofollow" />
    </Head>

    <div class="mx-auto max-w-xl px-4 py-24 text-center" data-testid="nsfw-gate">
        <h1 class="text-2xl font-semibold text-white">
            This title is marked NSFW
        </h1>
        <p class="mt-3 text-gray-400">
            This title is marked NSFW. Sign in to view it.
        </p>
        <div class="mt-8 flex justify-center gap-3">
            <AppButton
                :href="route('login', { redirect: route('anime.show', slug, false) })" label="Sign in"
            />
            <AppButton
                :href="route('home')" severity="secondary" outlined label="Go to the home page"
            />
        </div>
    </div>
</template>
