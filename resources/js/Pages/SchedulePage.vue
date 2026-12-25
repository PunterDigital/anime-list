<script setup lang="ts">
import { computed, onMounted, ref, shallowRef, type Component } from 'vue'
import { router, usePage } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'
import PageHeader from '@/Components/PageHeader.vue'
import ScheduleDayColumn from '@/Components/ScheduleDayColumn.vue'
import { useCountdown } from '@/composables/useCountdown'
import { addDays, localDateIn, mondayOf, zoneLabel } from '@/lib/timeZones'
import type { User } from '@/types'
import type { ScheduleSlot } from '@/types/schedule'

defineOptions({ layout: AppLayout })

const props = defineProps<{
    slots: ScheduleSlot[]
    weekOffset: number
    /** Around Sunday night a guest's week can start on two different Mondays. */
    firstMonday: string
    lastMonday: string
    myListOnly: boolean
    isAuth: boolean
}>()

const { now, timeZone } = useCountdown()

// The viewer's own days (card 6663), in the zone the times are shown in.
const localDate = computed(() => localDateIn(timeZone.value))
const today = computed(() => localDate.value(now.value))
const monday = computed(() => {
    const own = addDays(mondayOf(today.value), 7 * props.weekOffset)
    // A visitor whose clock is far off still gets a week the server sent.
    if (own < props.firstMonday) return props.firstMonday
    return own > props.lastMonday ? props.lastMonday : own
})

const days = computed(() => {
    const byDate = new Map<string, ScheduleSlot[]>()
    for (let i = 0; i < 7; i++) byDate.set(addDays(monday.value, i), [])
    for (const slot of props.slots) byDate.get(localDate.value(slot.airs_at))?.push(slot)
    return [...byDate].map(([date, slots]) => ({ date, slots, isToday: date === today.value }))
})

// On a phone one day is on screen at a time (card 6683): today's, until another is picked.
const picked = ref<string | null>(null)
const shownDay = computed(() => {
    const dates = days.value.map((day) => day.date)
    return [picked.value, today.value].find((date) => date !== null && dates.includes(date)) ?? monday.value
})
function dayPart(date: string, options: Intl.DateTimeFormatOptions): string {
    return new Date(`${date}T12:00:00Z`).toLocaleDateString('en-US', { ...options, timeZone: 'UTC' })
}
function pickDay(date: string) {
    picked.value = date
    // Someone far down a long day starts the next one at its top.
    window.scrollTo({ top: 0 })
}
const isEmpty = computed(() => days.value.every((day) => !day.slots.length))

// Card 6664: only for accounts that are on UTC without having picked it, so others don't download it.
const page = usePage<{ auth: { user: User | null } }>()
const TimeZoneQuestion = shallowRef<Component | null>(null)
onMounted(async () => {
    if (!page.props.auth.user?.timezone_is_default) return
    // A failed download only means the question comes next time.
    TimeZoneQuestion.value = await import('@/Components/TimeZoneQuestion.vue').then((part) => part.default, () => null)
})

function navigate(offset: number) {
    router.get(
        route('schedule'),
        {
            week: offset || undefined,
            my_list: props.myListOnly ? '1' : undefined,
        },
        { preserveScroll: false },
    )
}

function toggleWatchingOnly() {
    router.get(
        route('schedule'),
        {
            week: props.weekOffset || undefined,
            my_list: props.myListOnly ? undefined : '1',
        },
        { preserveScroll: true },
    )
}
</script>

<template>
    <Head title="Airing Schedule">
        <meta name="description" content="See what anime is airing this week on AniTrack." />
        <link rel="canonical" :href="route('schedule')" />
    </Head>

    <div class="space-y-6">
        <PageHeader title="Airing Schedule">
            <span data-test="schedule-zone">
                Times in {{ zoneLabel(timeZone, now) }}
                <Link v-if="isAuth" :href="route('settings')" aria-label="Change time zone" class="ml-1 text-primary-400 hover:text-primary-300">Change</Link>
            </span><template #actions>
                <div class="flex items-center gap-3">
                    <button
                        v-if="isAuth"
                        type="button"
                        :aria-pressed="myListOnly"
                        class="rounded-lg border px-3 py-1.5 text-sm transition"
                        :class="myListOnly
                            ? 'border-primary-500 bg-primary-600/20 text-primary-400'
                            : 'border-gray-700 bg-gray-900 text-gray-400 hover:text-gray-200'"
                        @click="toggleWatchingOnly"
                    >
                        My List
                    </button>

                    <!-- The same switch as on Top 100 (card 6710). -->
                    <div role="group" aria-label="Week" class="flex items-center gap-1 rounded-lg bg-gray-900 p-1">
                        <button
                            v-for="(label, offset) in ['This Week', 'Next Week']"
                            :key="label"
                            type="button"
                            :aria-pressed="weekOffset === offset"
                            class="rounded-md px-3 py-1.5 text-sm font-medium transition"
                            :class="weekOffset === offset
                                ? 'bg-gray-700 text-gray-100'
                                : 'text-gray-400 hover:text-gray-200'"
                            @click="weekOffset !== offset && navigate(offset)"
                        >
                            {{ label }}
                        </button>
                    </div>
                </div>
            </template>
        </PageHeader>

        <component :is="TimeZoneQuestion" v-if="TimeZoneQuestion" />

        <!-- Stays under the header (h-16) while the day scrolls. -->
        <div
            role="group"
            aria-label="Day"
            class="sticky top-16 z-30 -mx-4 grid grid-cols-7 gap-1 border-b border-gray-800 bg-gray-950 px-4 py-2 sm:hidden"
        >
            <button
                v-for="day in days"
                :key="day.date"
                type="button"
                :aria-pressed="day.date === shownDay"
                :aria-label="dayPart(day.date, { weekday: 'long', month: 'long', day: 'numeric' }) + (day.isToday ? ' (today)' : '')"
                class="flex h-12 flex-col items-center justify-center rounded-md text-xs font-medium transition"
                :class="[
                    day.date === shownDay ? 'bg-gray-700 text-gray-100' : 'text-gray-400',
                    day.isToday ? 'ring-1 ring-inset ring-primary-500' : '',
                ]"
                @click="pickDay(day.date)"
            >
                <span>{{ dayPart(day.date, { weekday: 'short' }) }}</span>
                <span class="text-sm">{{ Number(day.date.slice(8)) }}</span>
            </button>
        </div>

        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4 xl:grid-cols-7">
            <ScheduleDayColumn
                v-for="day in days"
                :key="day.date"
                :date="day.date"
                :slots="day.slots"
                :is-today="day.isToday"
                :class="day.date === shownDay ? '' : 'max-sm:hidden'"
            />
        </div>

        <div
            v-if="isEmpty"
            class="py-16 text-center text-gray-500"
        >
            <p>No episodes scheduled for {{ weekOffset ? 'next' : 'this' }} week.</p>
        </div>
    </div>
</template>
