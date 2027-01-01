<script setup lang="ts">
import TrackerIntro from '@/Components/TrackerIntro.vue'
import AppButton from '@/Components/ui/AppButton.vue'

/**
 * What AniTrack is, for visitors, under the anime on the front page (card 8607). It took over
 * the text of /welcome. Say only what the site does today: a feature behind a switch that is off
 * stays out.
 */
const link = 'text-primary-400 underline'
</script>

<template>
    <div class="space-y-16 border-t border-gray-800 pt-12 text-gray-400" data-test="front-page-text">
        <section class="mx-auto max-w-3xl text-center">
            <h2 class="text-3xl font-bold tracking-tight text-gray-50 sm:text-4xl">Track every anime you watch, all in one place</h2>
            <p class="mt-4 sm:text-lg">
                Build a watchlist, mark episodes watched, and keep up with seasonal releases. See when the next episode
                airs, and pick up where you left off on any device.
            </p>
            <div class="mt-8 flex flex-col items-center justify-center gap-3 sm:flex-row">
                <AppButton :href="route('register')" label="Sign up free" />
                <AppButton :href="route('login')" severity="secondary" outlined label="I already have an account" />
            </div>
            <p class="mt-4 text-sm">Free forever. No credit card. No ads, ever.</p>
        </section>

        <section class="grid divide-y divide-gray-800 rounded-2xl border border-gray-800 md:grid-cols-3 md:divide-x md:divide-y-0">
            <div class="p-6 sm:p-8">
                <h3 class="text-lg font-semibold text-gray-100">Never lose your place</h3>
                <p class="mt-2">
                    One tap marks an episode as watched. Your list is the same on every device you sign in on, with your
                    scores, dates and notes.
                </p>
            </div>
            <div class="p-6 sm:p-8">
                <h3 class="text-lg font-semibold text-gray-100">Find your next favourite</h3>
                <p class="mt-2">
                    Browse <Link :class="link" :href="route('seasonal')">this season</Link>, the
                    <Link :class="link" :href="route('top.rated')">top 100 anime</Link>, or the
                    <Link :class="link" :href="route('schedule')">airing schedule</Link> in your own time zone.
                </p>
            </div>
            <div class="p-6 sm:p-8">
                <h3 class="text-lg font-semibold text-gray-100">Share your list with friends</h3>
                <p class="mt-2">
                    Make your list public and send the link. It shows what you're watching, what you finished and how you
                    scored it. Or keep it private: that is how it starts.
                </p>
            </div>
        </section>

        <section class="rounded-2xl border border-gray-800 bg-gray-900/60 p-6 sm:p-10">
            <h2 class="text-2xl font-bold text-gray-50 sm:text-3xl">Coming from MyAnimeList? Bring your list with you</h2>
            <p class="mt-3 max-w-prose">
                <Link :class="link" :href="route('import')">Import your MyAnimeList export</Link> and your statuses, scores,
                episodes and dates come along. You see what was matched before anything is saved. Not sure yet? Compare
                AniTrack with <Link :class="link" :href="route('alternatives')">other MyAnimeList alternatives</Link>.
            </p>
        </section>

        <section class="mx-auto max-w-3xl text-center">
            <h2 class="text-2xl font-bold text-gray-50 sm:text-3xl">Free forever isn't a marketing line</h2>
            <p class="mt-4">
                AniTrack has no ads, no premium tier, and no plan to add either. It is built by anime fans for anime fans,
                on spare evenings. The older trackers feel ancient and the newer ones want a subscription. We just wanted a
                fast, modern place to keep our lists, so we made one.
            </p>
        </section>

        <TrackerIntro brief />
    </div>
</template>
