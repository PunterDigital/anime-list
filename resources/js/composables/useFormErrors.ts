import { computed, nextTick, watch } from 'vue'

interface FormWithErrors {
    data: () => object
    errors: object
    clearErrors: (...fields: never[]) => unknown
}

/**
 * Error handling shared by the account forms (card 6687): editing a field clears its error, a
 * failed save moves to the first field with one, and `throttle` is the server's "too many
 * tries" message (App\Support\TooManyTries), which belongs to no field.
 */
export function useFormErrors(form: FormWithErrors) {
    const errors = () => form.errors as Record<string, string | undefined>
    // Called on the form: it uses `this`.
    const clear = (field: string) => form.clearErrors(field as never)

    for (const field of Object.keys(form.data())) {
        watch(
            () => (form.data() as Record<string, unknown>)[field],
            () => {
                if (errors()[field]) clear(field)
                // "The passwords don't match" is reported on the first of the two boxes.
                if (field === 'password_confirmation' && errors().password) clear('password')
            },
        )
    }

    async function focusFirstError(root: HTMLElement | null) {
        await nextTick()
        root?.querySelector<HTMLElement>('[aria-invalid="true"]')?.focus()
    }

    return { throttle: computed(() => errors().throttle), focusFirstError }
}
