<script setup lang="ts">
import { computed } from 'vue'
import { Link } from '@inertiajs/vue3'

// The site's one button (cards 4272 and 6706): 42 px high, or 36 with size="small".
// With `href` it's a link that looks the same: a visit without a page load, or a plain
// <a> with `external` (another site, or a page that needs a full load).
const props = withDefaults(defineProps<{
    label?: string
    severity?: 'primary' | 'secondary' | 'danger'
    text?: boolean
    outlined?: boolean
    size?: 'small'
    loading?: boolean
    disabled?: boolean
    type?: 'button' | 'submit' | 'reset'
    href?: string
    external?: boolean
}>(), {
    label: undefined,
    severity: 'primary',
    text: false,
    outlined: false,
    size: undefined,
    loading: false,
    disabled: false,
    type: 'button',
    href: undefined,
    external: false,
})

const variants = {
    primary: {
        solid: 'border-control-accent bg-control-accent text-control-on-accent not-disabled:hover:border-control-accent-hover not-disabled:hover:bg-control-accent-hover not-disabled:active:border-control-accent-active not-disabled:active:bg-control-accent-active',
        text: 'border-transparent bg-transparent text-control-accent-text not-disabled:hover:bg-control-accent-text/10 not-disabled:active:bg-control-accent-text/20',
        outlined: 'border-control-accent-text bg-transparent text-control-accent-text not-disabled:hover:bg-control-accent-text/10 not-disabled:active:bg-control-accent-text/20',
    },
    secondary: {
        solid: 'border-control-secondary bg-control-secondary text-control-secondary-text not-disabled:hover:border-control-secondary-hover not-disabled:hover:bg-control-secondary-hover not-disabled:hover:text-control-secondary-text-hover not-disabled:active:border-control-secondary-active not-disabled:active:bg-control-secondary-active',
        text: 'border-transparent bg-transparent text-control-secondary-text not-disabled:hover:bg-control-secondary-hover not-disabled:active:bg-control-secondary-active',
        outlined: 'border-control-border bg-transparent text-control-secondary-text not-disabled:hover:bg-control-secondary-hover not-disabled:active:bg-control-secondary-active',
    },
    danger: {
        solid: 'border-control-danger bg-control-danger text-gray-950 not-disabled:hover:opacity-90',
        text: 'border-transparent bg-transparent text-control-danger not-disabled:hover:bg-control-danger/4 not-disabled:active:bg-control-danger/16',
        outlined: 'border-control-danger-border bg-transparent text-control-danger not-disabled:hover:bg-control-danger/4 not-disabled:active:bg-control-danger/16',
    },
} as const

// A busy button keeps its size and the focus, and ignores presses (card 6714). `disabled`
// would drop the focus, and then Escape no longer reached the dialog around it (card 6667).
function onClick(event: MouseEvent) {
    if (!props.loading) return
    event.preventDefault()
    event.stopImmediatePropagation()
}

const classes = computed(() => [
    'relative inline-flex cursor-pointer select-none items-center justify-center gap-2 rounded-lg border align-bottom font-medium leading-normal',
    'transition-[background-color,color,border-color,outline-color,box-shadow] duration-200',
    'focus-visible:outline focus-visible:outline-1 focus-visible:outline-offset-2 focus-visible:outline-control-accent-text',
    'disabled:cursor-default disabled:opacity-60 aria-busy:cursor-default',
    props.size === 'small' ? 'min-h-10 px-3 sm:min-h-9 py-1.5 text-sm' : 'min-h-[2.625rem] px-4 py-2 text-base',
    variants[props.severity][props.text ? 'text' : props.outlined ? 'outlined' : 'solid'],
])
</script>

<template>
    <component :is="external ? 'a' : Link" v-if="href" :href="href" :class="classes"><slot>{{ label }}</slot></component>
    <button
        v-else
        :type="type"
        :class="classes"
        :disabled="disabled && !loading"
        :aria-disabled="loading || undefined"
        :aria-busy="loading || undefined"
        @click="onClick"
    >
        <svg
            v-if="loading"
            class="absolute size-4 animate-spin"
            viewBox="0 0 24 24"
            fill="none"
            aria-hidden="true"
        >
            <circle cx="12" cy="12" r="9" stroke="currentColor" stroke-opacity="0.25" stroke-width="3" />
            <path d="M21 12a9 9 0 0 0-9-9" stroke="currentColor" stroke-width="3" stroke-linecap="round" />
        </svg>
        <span class="inline-flex items-center gap-2" :class="loading ? 'opacity-25' : ''"><slot>{{ label }}</slot></span>
    </button>
</template>
