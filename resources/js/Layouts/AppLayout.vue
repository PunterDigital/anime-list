<script setup lang="ts">
import { computed, onMounted, shallowRef, watch, type Component } from 'vue'
import { usePage } from '@inertiajs/vue3'
import AppNavbar from '@/Components/AppNavbar.vue'
import AppFooter from '@/Components/AppFooter.vue'
import AppToast from '@/Components/ui/AppToast.vue'
import { useFeature } from '@/composables/useFeature'
import { useFlashToast } from '@/composables/useFlashToast'

const page = usePage<{ auth: { user: import('@/types').User | null } }>()
const user = computed(() => page.props.auth.user)
const isAuthenticated = computed(() => !!user.value)

useFlashToast()

// Ads are off (card 5715): the banner's code downloads only when the flag is on.
const ads = useFeature('ads')
const banner = shallowRef<Component>()
onMounted(() => watch(ads, (on) => {
    if (on) import('@/Components/AdBanner.vue').then((part) => { banner.value = part.default }, () => {})
}, { immediate: true }))
</script>

<template>
    <div class="min-h-screen bg-gray-950 text-gray-100 dark">
        <AppNavbar :user="user" :is-authenticated="isAuthenticated" />
        <main class="container mx-auto px-4 py-6">
            <slot />
        </main>
        <!-- The reset page's address holds a one-time link: no outside script there (card 6669). -->
        <component :is="banner" v-if="banner && page.component !== 'ResetPasswordPage'" />
        <AppFooter />
        <AppToast />
    </div>
</template>
