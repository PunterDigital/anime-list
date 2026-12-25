import { onBeforeUnmount, onMounted, type Ref } from 'vue'

/**
 * A click on `<label for>` only reaches real form fields. This does the same for a control that
 * is a `<span role="combobox">` or `role="slider"` (card 6685).
 */
export function useLabelClick(id: string | undefined, focus: Ref<HTMLElement | null>) {
    let label: HTMLLabelElement | null = null
    const onClick = () => focus.value?.focus()

    onMounted(() => {
        label = id ? document.querySelector(`label[for="${CSS.escape(id)}"]`) : null
        label?.addEventListener('click', onClick)
    })
    onBeforeUnmount(() => label?.removeEventListener('click', onClick))
}
