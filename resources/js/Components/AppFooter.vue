<script setup lang="ts">
import { computed } from 'vue'
import { usePage } from '@inertiajs/vue3'
import { useFeature } from '@/composables/useFeature'
import type { BusinessInfo } from '@/types'

const page = usePage<{ business: BusinessInfo | null }>()
const business = computed(() => page.props.business)

const publicApiEnabled = useFeature('public-api')
const companyPagesEnabled = useFeature('company-pages')
// Card 4481: the public blog.
const blogEnabled = useFeature('blog')
// Card 6680: these three pages had no link anywhere.
const studioPages = useFeature('studio-pages')
const peoplePages = useFeature('voice-actor-pages')
// Card 7037: totals from everyone's lists.
const siteStats = useFeature('site-stats')
</script>

<template>
    <footer class="mt-16 border-t border-gray-800 bg-gray-950">
        <div class="container mx-auto px-4 py-10">
            <!-- The links' look is set once here: a class on each one is in the HTML of every page. -->
            <div class="grid grid-cols-1 gap-8 sm:grid-cols-2 lg:grid-cols-4 [&_a]:text-gray-500 [&_a]:transition [&_a:hover]:text-gray-200">
                <!-- Navigation -->
                <div>
                    <h2 class="mb-3 text-sm font-semibold text-gray-300">Navigate</h2>
                    <ul class="space-y-2 text-sm">
                        <li><Link :href="route('home')">Home</Link></li>
                        <li><Link :href="route('anime.index')">Browse Anime</Link></li>
                        <li><Link :href="route('seasonal')">Seasonal</Link></li>
                        <li><Link :href="route('schedule')">Schedule</Link></li>
                        <li><Link :href="route('top.rated')">Top Anime</Link></li>
                        <li v-if="studioPages"><Link :href="route('studios.index')">Studios</Link></li>
                        <li v-if="studioPages"><Link :href="route('producers.index')">Producers</Link></li>
                        <li v-if="peoplePages"><Link :href="route('people.index')">Voice Actors</Link></li>
                        <li v-if="siteStats"><Link :href="route('stats')">Statistics</Link></li>
                        <li><Link :href="route('alternatives')">MAL Alternatives</Link></li>
                        <li v-if="blogEnabled"><Link :href="route('blog.index')">Blog</Link></li>
                        <li v-if="publicApiEnabled"><Link :href="route('developers')">Developers</Link></li>
                    </ul>
                </div>

                <!-- Company -->
                <div>
                    <h2 class="mb-3 text-sm font-semibold text-gray-300">AniTrack</h2>
                    <p class="text-sm text-gray-500">
                        Track your anime, discover new shows, and share your list with friends.
                    </p>
                    <ul v-if="companyPagesEnabled" class="mt-3 space-y-2 text-sm">
                        <li><Link :href="route('about')">About</Link></li>
                        <li><Link :href="route('how-it-works')">How It Works</Link></li>
                        <li><Link :href="route('contact')">Contact</Link></li>
                    </ul>
                    <p class="mt-3 text-xs text-gray-600">
                        Anime data provided by
                        <a href="https://anilist.co" target="_blank" rel="noopener noreferrer" class="underline transition hover:text-gray-200">AniList</a>.
                    </p>
                </div>

                <!-- Legal -->
                <div>
                    <h2 class="mb-3 text-sm font-semibold text-gray-300">Legal</h2>
                    <ul class="space-y-2 text-sm">
                        <li><Link :href="route('terms')">Terms of Service</Link></li>
                        <li><Link :href="route('privacy')">Privacy Policy</Link></li>
                        <li><a href="/sitemap.xml">Sitemap</a></li>
                    </ul>
                </div>

                <!-- Business information -->
                <div v-if="business">
                    <h2 class="mb-3 text-sm font-semibold text-gray-300">Business Information</h2>
                    <address class="text-sm not-italic leading-relaxed text-gray-500">
                        {{ business.name }}<br />
                        {{ business.address.street }}<br />
                        {{ business.address.district }}<br />
                        {{ business.address.postcode }}<br />
                        {{ business.address.country }}
                    </address>
                    <dl class="mt-3 space-y-1 text-xs text-gray-500">
                        <div class="flex gap-1">
                            <dt class="text-gray-600">Business No:</dt>
                            <dd>{{ business.business_number }}</dd>
                        </div>
                        <div class="flex gap-1">
                            <dt class="text-gray-600">VAT Number:</dt>
                            <dd>{{ business.vat_number }}</dd>
                        </div>
                    </dl>
                </div>
            </div>

            <div class="mt-8 border-t border-gray-800/50 pt-6 text-center text-xs text-gray-600">
                &copy; {{ new Date().getFullYear() }} AniTrack
            </div>
        </div>
    </footer>
</template>
