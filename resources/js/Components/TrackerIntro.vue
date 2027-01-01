<script setup lang="ts">
/**
 * What AniTrack is, in words, at the end of the front page for visitors and search engines
 * (card 8020). Say only what the site does today: a feature behind a switch that is off stays out.
 */
defineProps<{
    /** Without the part that FrontPageText already says (card 8607). */
    brief?: boolean
}>()

const questions = [
    {
        question: 'Is AniTrack free?',
        answer: 'Yes. There is no paid version and there are no ads.',
    },
    {
        question: 'Can I look around without an account?',
        answer: 'Yes. Search, the schedule, the season pages and the top lists are open to everyone. You need an account to keep a list.',
    },
    {
        question: 'Who can see my list?',
        answer: 'Only you, until you make it public. You can switch that on or off whenever you like.',
    },
    {
        question: 'Does it work on my phone?',
        answer: 'Yes, in the browser. Sign in on any phone, tablet or computer and your list is the same everywhere.',
    },
    {
        question: 'Where does the anime data come from?',
        answer: 'From AniList. Shows that are airing are refreshed every six hours, and the airing schedule every hour.',
    },
]
</script>

<template>
    <section class="space-y-8 border-t border-gray-800 pt-8 text-gray-400" data-test="tracker-intro">
        <div>
            <h2 class="text-2xl font-bold text-gray-100">What is an anime tracker?</h2>
            <p class="mt-2 max-w-prose">
                An anime tracker remembers what you watch, so you don't have to. It keeps the shows you want to see, the
                episode you stopped at, and what you thought of the ones you finished. That helps most when you follow
                several shows at once, or come back to one after a few months.
            </p>
        </div>

        <div v-if="!brief" class="grid gap-8 md:grid-cols-2">
            <div>
                <h3 class="font-semibold text-gray-200">Your watchlist, episode by episode</h3>
                <p class="mt-2 max-w-prose">
                    Put a show on your list as planned, watching, on hold, completed or dropped. One press adds an episode, and
                    you can give a score from 1 to 10, dates and notes. Playlists group titles in your own order, for a
                    marathon or to share with a friend.
                </p>
            </div>
            <div>
                <h3 class="font-semibold text-gray-200">What airs, and when</h3>
                <p class="mt-2 max-w-prose">
                    The <Link class="text-primary-400 underline" :href="route('schedule')">airing schedule</Link> shows this week's episodes in your own time zone.
                    See everything from <Link class="text-primary-400 underline" :href="route('seasonal')">the current season</Link>, or start with
                    the <Link class="text-primary-400 underline" :href="route('top.rated')">top 100 anime</Link> when you don't know what to watch next.
                </p>
            </div>
            <div>
                <h3 class="font-semibold text-gray-200">Coming from MyAnimeList</h3>
                <p class="mt-2 max-w-prose">
                    <Link class="text-primary-400 underline" :href="route('import')">Import your MyAnimeList export</Link> and your statuses, scores, episodes and
                    dates come along. You see what was matched before anything is saved. Not sure yet? Compare
                    AniTrack with <Link class="text-primary-400 underline" :href="route('alternatives')">other MyAnimeList alternatives</Link>.
                </p>
            </div>
            <div>
                <h3 class="font-semibold text-gray-200">Start your list</h3>
                <p class="mt-2 max-w-prose">
                    <Link class="text-primary-400 underline" :href="route('register')">Create a free account</Link>, search for a show you're watching, and add it.
                    Your next episode is waiting there when you come back.
                </p>
            </div>
        </div>

        <div>
            <h2 class="text-2xl font-bold text-gray-100">Common questions</h2>
            <div class="mt-4 grid gap-6 md:grid-cols-2">
                <div v-for="item in questions" :key="item.question">
                    <h3 class="font-semibold text-gray-200">{{ item.question }}</h3>
                    <p class="mt-2 max-w-prose">{{ item.answer }}</p>
                </div>
            </div>
        </div>
    </section>
</template>
