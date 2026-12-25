<script setup lang="ts">
import { computed, onMounted, shallowRef, type Component } from 'vue'
import { router, usePage } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'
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
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h1 class="text-2xl font-bold text-gray-100">Airing Schedule</h1>
                <p class="mt-1 text-sm text-gray-400" data-test="schedule-zone">
                    Times in {{ zoneLabel(timeZone, now) }}
                    <Link v-if="isAuth" :href="route('settings')" aria-label="Change time zone" class="ml-1 text-primary-400 hover:text-primary-300">Change</Link>
                </p>
            </div>
            <div class="flex items-center gap-3">
                <button
                    v-if="isAuth"
                    class="rounded-lg border px-3 py-1.5 text-sm transition"
                    :class="myListOnly
                        ? 'border-primary-500 bg-primary-600/20 text-primary-400'
                        : 'border-gray-700 bg-gray-900 text-gray-400 hover:text-gray-200'"
                    @click="toggleWatchingOnly"
                >
                    My List
                </button>

                <div class="flex items-center gap-1">
                    <button
                        :disabled="weekOffset === 0"
                        class="rounded-lg border border-gray-700 bg-gray-900 px-3 py-1.5 text-sm text-gray-400 transition hover:text-gray-200 disabled:cursor-not-allowed disabled:opacity-40"
                        @click="navigate(0)"
                    >
                        This Week
                    </button>
                    <button
                        :disabled="weekOffset === 1"
                        class="rounded-lg border border-gray-700 bg-gray-900 px-3 py-1.5 text-sm text-gray-400 transition hover:text-gray-200 disabled:cursor-not-allowed disabled:opacity-40"
                        @click="navigate(1)"
                    >
                        Next Week
                    </button>
                </div>
            </div>
        </div>

        <component :is="TimeZoneQuestion" v-if="TimeZoneQuestion" />

        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-7">
            <ScheduleDayColumn
                v-for="day in days"
                :key="day.date"
                :date="day.date"
                :slots="day.slots"
                :is-today="day.isToday"
            />
        </div>

        <div
            v-if="isEmpty"
            class="py-16 text-center text-gray-500"
        >
            <p>No episodes scheduled for this week.</p>
        </div>
    </div>
</template>
