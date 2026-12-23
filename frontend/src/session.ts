import { readonly, ref } from 'vue'

import { fetchMe, logout as apiLogout, type Me } from './api/me'
import { ApiError } from './api/errors'
import type { ApiClient } from './api/http'
import { dropPreloads } from './preload-generation'

/**
 * The signed-in user, shared app-wide. `loaded` turns true once /api/me gave an answer (the user or
 * a 401), so the router guard fetches it once; after a failure (5xx, network) it retries next time.
 */
const user = ref<Me | null>(null)
const loaded = ref(false)

export const session = readonly({ user, loaded })

/** Reloads the user from the API. A 401 means "not signed in"; other errors propagate. */
export async function refreshSession(client?: ApiClient): Promise<Me | null> {
  try {
    user.value = await fetchMe(client)
  } catch (error) {
    if (!isUnauthenticated(error)) {
      throw error
    }
    endSession()
  }
  loaded.value = true
  return user.value
}

let priming: Promise<void> | null = null

/**
 * Loads the session once and shares the request: the router calls this when a navigation starts, so /api/me travels
 * together with the screen's code (ADR 0014). After a failure the next call tries again.
 */
export function primeSession(): Promise<void> {
  if (loaded.value) return Promise.resolve()
  priming ??= refreshSession()
    .then(() => undefined)
    .finally(() => {
      priming = null
    })
  return priming
}

/**
 * Ends the session on the server. The user is only cleared locally once the server confirmed it
 * (or answers 401: already signed out); otherwise the error propagates and the session stays, so
 * the UI never claims a sign-out that did not happen.
 */
export async function signOut(client?: ApiClient): Promise<void> {
  try {
    await apiLogout(client)
  } catch (error) {
    if (!isUnauthenticated(error)) {
      throw error
    }
  }
  endSession()
}

/** The one end of a session: nothing of this user stays behind for the next person on this device. */
function endSession(): void {
  user.value = null
  dropPreloads()
  clearOfflineCopies()
}

/**
 * Removes the offline copies of work orders (ADR 0082) on sign-out, so the next person on this device does not see
 * them. Inline instead of importing the offline module, to keep it out of the main bundle; the prefix is
 * `OFFLINE_PREFIX` in offline/werkorders-offline.ts.
 */
function clearOfflineCopies(): void {
  try {
    for (const key of Object.keys(localStorage)) {
      if (key.startsWith('aquatech_offline_')) localStorage.removeItem(key)
    }
  } catch {
    // No storage (private mode, blocked): nothing to clear.
  }
}

/**
 * The API reported the session as gone (expired elsewhere): forget the user without a request. The offline copies go
 * too, as on sign-out: on a shared device the next person must not see them (review PR 707).
 */
export function forgetUser(): void {
  endSession()
}

/** The API says 2FA is missing although the local session thinks otherwise: align it, so /beveiliging offers the setup. */
export function markTwoFactorMissing(): void {
  if (user.value !== null) {
    user.value = { ...user.value, two_factor_enabled: false }
  }
}

/** Whether a list of rights meets this demand: `a|b` asks for one of them, `a+b` for both. */
export function meets(rights: readonly string[], right: string): boolean {
  return right.split('+').every((part) => part.split('|').some((key) => rights.includes(key)))
}

/** Whether the signed-in user has this right (see `meets`). Only for showing and hiding: the API enforces rights itself. */
export function can(right: string): boolean {
  return meets(session.user?.rights ?? [], right)
}

/** Rights with which the block and the bell of open tasks can hold something (backend: Dashboard\OpenTasks). */
export const TASK_RIGHTS = 'planning.inzien|verkooporders.inzien|facturen.inzien|inkoop.inzien|artikelen.inzien'

/** Whether a module is on (Beheer > Modules). Only for showing and hiding: the API refuses writing itself. */
export function moduleOn(key: string): boolean {
  return session.user?.modules?.[key] !== false
}

/** Nieuws was read: the badge in the sidebar goes away without asking /api/me again. */
export function clearNewsUnread(): void {
  if (user.value !== null && user.value.news_unread !== 0) {
    user.value = { ...user.value, news_unread: 0 }
  }
}

function isUnauthenticated(error: unknown): boolean {
  return error instanceof ApiError && error.status === 401
}

/** Only same-origin app paths are accepted as a post-login destination (no open redirect). */
export function safeRedirect(target: unknown): string {
  if (typeof target !== 'string' || !target.startsWith('/') || target.startsWith('//') || target.includes('\\')) {
    return '/'
  }
  return target
}

/** Test helper: reset the module state between tests. */
export function resetSessionForTests(): void {
  user.value = null
  loaded.value = false
  priming = null
}
