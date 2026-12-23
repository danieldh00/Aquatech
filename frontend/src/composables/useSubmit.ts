import { onBeforeUnmount, ref, watchEffect, type Ref } from 'vue'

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

  /** Shows messages of our own at their fields, for input that must not be sent; false when there are none. */
  function refuse(messages: Record<string, string | false>): boolean {
    const own = Object.entries(messages).filter((entry): entry is [string, string] => entry[1] !== false)
    if (own.length === 0) return false
    fieldErrors.value = Object.fromEntries(own.map(([field, message]) => [field, [message]]))
    error.value = 'Controleer de invoer.'
    return true
  }

  /** First message for a field, for display under its input. */
  function fieldError(name: string): string | undefined {
    return fieldErrors.value[name]?.[0]
  }

  return { busy, error, fieldErrors, fieldError, refuse, run }
}

// Lives here (not in its own file) so the build adds no extra chunk to the preload map of the main bundle.
/** Name of the record that is open (article code, invoice number); a detail screen sets it, the top bar shows it. */
const recordLabel = ref<string | null>(null)

/** The record label as the top bar reads it. */
export const currentRecordLabel: Readonly<Ref<string | null>> = recordLabel

/**
 * Lets a detail screen name the open record in the trail of the top bar ("Artikelen > Artikelen > UD.KBI.20.12").
 * An empty or missing value falls back to a generic label; the name is cleared when the screen goes away.
 */
export function useRecordLabel(label: () => string | null | undefined): void {
  let mine: string | null = null
  watchEffect(() => {
    const value = label()
    mine = value === null || value === undefined || value.trim() === '' ? null : value.trim()
    recordLabel.value = mine
  })
  onBeforeUnmount(() => {
    // A screen that opens before this one unmounts has already set its own name; only clear what is still ours.
    if (recordLabel.value === mine) recordLabel.value = null
  })
}

/** Group and page of the open Beheer screen; the Beheer menu sets it, the top bar shows it after "Beheer". */
const beheerTrailState = ref<{ group: string; page: string } | null>(null)

/** The Beheer group and page as the top bar reads them. */
export const currentBeheerTrail: Readonly<Ref<{ group: string; page: string } | null>> = beheerTrailState

/** Lets the Beheer menu name the open page ("Koppelingen", "DPD verzendlabels") for the top bar; cleared when it goes away. */
export function useBeheerTrail(trail: () => { group: string; page: string } | null): void {
  watchEffect(() => {
    beheerTrailState.value = trail()
  })
  onBeforeUnmount(() => {
    beheerTrailState.value = null
  })
}
