import { ApiValidationError } from '@/api/errors'

import { fetchPushState, forgetPhone, registerPhone, type PhoneSubscription } from './api/push'
import { platformOf, runsAsApp } from './install-tip'

/**
 * Push notifications on this phone (Melding: TAK-0146). The browser asks permission once; after that the phone gets a
 * subscription at its push service, which the server gets to send to. An iPhone only allows it once the app is on the
 * home screen. The service worker (/pwa/sw.js) shows the notification and opens the right screen on a tap.
 */
export type PushSupport = 'ok' | 'unsupported' | 'needs-home-screen'

/** Key of "Later" on the start card: the card stays away for a week. */
export const PUSH_CARD_KEY = 'aquatech_pwa_push_card_later'

/** The user who signed out on this phone with notifications on: at the next sign-in of the same user they come back. */
const RESUME_KEY = 'aquatech_pwa_push_resume'
/** Signing out never waits longer than this for the push service. */
const SIGN_OUT_WAIT_MS = 3000
const CARD_PAUSE_MS = 7 * 24 * 60 * 60 * 1000

/** Whether this phone can get push notifications, or what is needed first. */
export function pushSupport(win: Window = window): PushSupport {
  const ios = platformOf(win.navigator.userAgent, win.navigator.maxTouchPoints) === 'ios'
  if (ios && !runsAsApp(win)) return 'needs-home-screen'
  if (!('serviceWorker' in win.navigator) || !('PushManager' in win) || !('Notification' in win)) return 'unsupported'
  return 'ok'
}

/** The permission of the browser: 'default' (not asked yet), 'granted' or 'denied'. */
export function pushPermission(win: Window = window): NotificationPermission {
  return 'Notification' in win ? Notification.permission : 'denied'
}

/** Whether the start card that asks for notifications shows: not asked yet, and no "Later" in the last week. */
export function showPushCard(storage: Storage, now = Date.now()): boolean {
  try {
    const later = Number(storage.getItem(PUSH_CARD_KEY) ?? '0')
    return !(later > 0 && now - later < CARD_PAUSE_MS)
  } catch {
    return true
  }
}

/** "Later" on the start card. */
export function pushCardLater(storage: Storage, now = Date.now()): void {
  try {
    storage.setItem(PUSH_CARD_KEY, String(now))
  } catch {
    // Private mode without storage: the card shows again next time.
  }
}

/** The server's public key (base64url) as the bytes PushManager.subscribe expects. */
export function keyBytes(base64Url: string): Uint8Array<ArrayBuffer> {
  const base64 = base64Url.replace(/-/g, '+').replace(/_/g, '/').padEnd(Math.ceil(base64Url.length / 4) * 4, '=')
  const raw = atob(base64)
  const bytes = new Uint8Array(new ArrayBuffer(raw.length))
  for (let i = 0; i < raw.length; i++) bytes[i] = raw.charCodeAt(i)
  return bytes
}

/** Whether the subscription was made for this public key (it changes only when the server key is made again). */
export function sameKey(subscription: PushSubscription, publicKey: string): boolean {
  const own = subscription.options.applicationServerKey
  if (own === null) return false
  const wanted = keyBytes(publicKey)
  const given = new Uint8Array(own)
  return given.length === wanted.length && given.every((byte, index) => byte === wanted[index])
}

/** A short name of the device, so the user recognises it. */
export function deviceLabel(userAgent: string): string {
  if (/iPhone/.test(userAgent)) return 'iPhone'
  if (/iPad/.test(userAgent)) return 'iPad'
  if (/Android/.test(userAgent)) return 'Android'
  return 'Browser'
}

function asPhone(subscription: PushSubscription): PhoneSubscription | null {
  const json = subscription.toJSON()
  const p256dh = json.keys?.p256dh
  const auth = json.keys?.auth
  if (json.endpoint === undefined || p256dh === undefined || auth === undefined) return null
  return { endpoint: json.endpoint, keys: { p256dh, auth } }
}

async function registration(): Promise<ServiceWorkerRegistration> {
  return navigator.serviceWorker.ready
}

/** The subscription on this phone now, also asked from /app/: `ready` never answers there, the worker belongs to /pwa/. */
async function currentSubscription(): Promise<PushSubscription | null> {
  const worker = await navigator.serviceWorker.getRegistration('/pwa/')
  return worker === undefined ? null : worker.pushManager.getSubscription()
}

/**
 * Makes sure this phone is subscribed with the server's current key and known to the server. Asks the permission
 * when it was not asked yet (call it from a tap: the browser only asks after a user action).
 * @returns false when the user refused or the phone cannot
 */
export async function enablePush(publicKey: string): Promise<boolean> {
  if (pushSupport() !== 'ok') return false
  const permission = pushPermission() === 'default' ? await Notification.requestPermission() : pushPermission()
  if (permission !== 'granted') return false
  const worker = await registration()
  let subscription = await worker.pushManager.getSubscription()
  if (subscription !== null && !sameKey(subscription, publicKey)) {
    await subscription.unsubscribe()
    subscription = null
  }
  subscription ??= await worker.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: keyBytes(publicKey) })
  const phone = asPhone(subscription)
  if (phone === null) return false
  try {
    await registerPhone(phone, deviceLabel(navigator.userAgent))
  } catch (error) {
    // Refused for good, not a lost connection: a subscription that stays would say that notifications are on.
    if (error instanceof ApiValidationError) await subscription.unsubscribe().catch(() => undefined)
    throw error
  }
  localStorage.removeItem(RESUME_KEY)
  return true
}

/** Stops notifications on this phone: the subscription goes and the server forgets the phone. */
export async function disablePush(): Promise<void> {
  if (!('serviceWorker' in navigator)) return
  const subscription = await currentSubscription()
  if (subscription === null) return
  await forgetPhone(subscription.endpoint).catch(() => undefined)
  await subscription.unsubscribe()
}

/**
 * Before signing out: the next person with this phone must not get the notifications of this user. Best effort and
 * bounded in time, so a failing push service never keeps the user signed in.
 */
export async function pausePush(userId: string): Promise<void> {
  const pause = async (): Promise<void> => {
    if (!(await phoneSubscribed())) return
    localStorage.setItem(RESUME_KEY, userId)
    await disablePush()
  }
  await Promise.race([pause().catch(() => undefined), new Promise((resolve) => { setTimeout(resolve, SIGN_OUT_WAIT_MS) })])
}

/** Whether this user had notifications on this phone when he signed out. The mark of another user goes. */
function resumes(userId: string): boolean {
  const paused = localStorage.getItem(RESUME_KEY)
  if (paused !== null && paused !== userId) localStorage.removeItem(RESUME_KEY)
  return paused === userId && pushSupport() === 'ok' && pushPermission() === 'granted'
}

/** Whether this phone has a subscription now. */
export async function phoneSubscribed(): Promise<boolean> {
  if (pushSupport() !== 'ok' || pushPermission() !== 'granted') return false
  return (await currentSubscription()) !== null
}

/**
 * On opening the app: with permission given and a subscription on this phone, keeps it in step with the server (a new
 * server key, or a subscription the push service renewed), and turns it on again for the user who signed out with it on.
 * Quiet: a failure only means no notifications until the next open. Asks the server nothing when this phone has no
 * notifications.
 */
export async function keepPushInStep(userId: string): Promise<void> {
  try {
    const resume = resumes(userId)
    if (!resume && !(await phoneSubscribed())) return
    const state = await fetchPushState()
    if (state.on && state.public_key !== null) await enablePush(state.public_key)
    localStorage.removeItem(RESUME_KEY)
  } catch {
    // Next open tries again.
  }
}
