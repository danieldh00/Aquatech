import { ref } from 'vue'

import { ApiError, ApiValidationError, type FieldErrors } from '@/api/errors'

/**
 * Form submit state: busy flag, a general Dutch error message and per-field messages from HTTP 422.
 * `run` never throws for API errors; it returns true on success so the caller can move on.
 */
export function useSubmit() {
  const busy = ref(false)
  const error = ref<string | null>(null)
  const fieldErrors = ref<FieldErrors>({})

  async function run(action: () => Promise<unknown>): Promise<boolean> {
    if (busy.value) {
      return false
    }
    busy.value = true
    error.value = null
    fieldErrors.value = {}
    try {
      await action()
      return true
    } catch (e) {
      if (e instanceof ApiValidationError) {
        fieldErrors.value = e.fieldErrors
        error.value = e.userMessage
      } else if (e instanceof ApiError) {
        error.value = e.userMessage
      } else {
        throw e
      }
      return false
    } finally {
      busy.value = false
    }
  }

  /** First message for a field, for display under its input. */
  function fieldError(name: string): string | undefined {
    return fieldErrors.value[name]?.[0]
  }

  return { busy, error, fieldErrors, fieldError, run }
}
