/**
 * Start of the Beregeningsplanner page (/app/beregening/, ADR 0077). The planner is the code of the old planner
 * (src/planner/ui) on top of the planner core (src/planner/kern), both unchanged apart from the module wrapper. This
 * file gives that code what the old app gave it: the helpers on `window` (AquatechCommon, AquatechEnv, AquatechCaptcha)
 * and a `fetch` that sends the relative `api/...` addresses of the old code to the Laravel API with Sanctum's CSRF
 * token. Without a session the page goes to sign in, except with ?tekenen (drawing without an account).
 */
import './ui/brand.css'
import './ui/app.css'

import { readCookie } from '@/api/http'
import { askConfirm, askText } from '@/components/ui/ask-confirm'
import { token as captchaToken } from '@/planner/captcha'
import { loadExcel } from '@/planner/excel'
import { mountPlannerNav } from '@/planner/nav'
import { install as installBom } from '@/planner/kern/bom.js'
import { install as installCatalog } from '@/planner/kern/catalog.js'
import { install as installConcept } from '@/planner/kern/concept.js'
import { install as installGeometry } from '@/planner/kern/geometry.js'
import { install as installHydraulics } from '@/planner/kern/hydraulics.js'
import { install as installPlanner } from '@/planner/kern/planner.js'
import { install as installSprinklerLib } from '@/planner/kern/sprinklerlib.js'
import { install as installApp } from '@/planner/ui/app.js'
import { install as installAppControle } from '@/planner/ui/app-controle.js'
import { install as installAutoTrace } from '@/planner/ui/autotrace.js'
import { install as installEditor } from '@/planner/ui/editor.js'
import { install as installLocalRecog } from '@/planner/ui/localrecog.js'
import { install as installPlanImport } from '@/planner/ui/planimport.js'
import { plannerShopOf, type PlannerShop } from '@/planner/shop'
import { install as installShopCatalog } from '@/planner/ui/shopcatalog.js'
import { install as installSimulation } from '@/planner/kern/simulation.js'
import { install as installWalkthrough } from '@/planner/ui/walkthrough.js'

/** Same order as the script tags of the old page: every file reads the globals of the files before it. */
const INSTALLERS: ((target: object) => void)[] = [
  installGeometry, installSprinklerLib, installCatalog, installShopCatalog, installPlanner, installHydraulics,
  installSimulation, installBom, installPlanImport, installAutoTrace, installConcept, installLocalRecog, installEditor,
  installApp, installWalkthrough, installAppControle,
]

/** The answer of /api/me as far as the planner reads it. */
interface Me {
  id: string
  name: string
  email: string
  two_factor_missing?: boolean
  rights: string[]
  modules?: Record<string, boolean>
  news_unread?: number
  role?: { kind?: string } | null
}

/** /api/me in the shape the old planner reads (`me.user`, `me.rights`). */
interface OldMe {
  user: { id: string; name: string; displayName: string; email: string }
  rights: string[]
  shop: PlannerShop | null
}

declare global {
  interface Window {
    AquatechCommon?: unknown
    AquatechEnv?: unknown
    AquatechCaptcha?: unknown
  }
}

const nativeFetch = window.fetch.bind(window)
const drawingWithoutAccount = new URLSearchParams(window.location.search).has('tekenen')

/** Fetches Sanctum's CSRF cookie when it is missing and returns the token. */
async function csrfToken(): Promise<string> {
  let token = readCookie(document.cookie, 'XSRF-TOKEN')
  if (token === null) {
    await nativeFetch('/sanctum/csrf-cookie', { credentials: 'same-origin', headers: { Accept: 'application/json' } })
    token = readCookie(document.cookie, 'XSRF-TOKEN')
  }
  return token ?? ''
}

/**
 * The fetch of the planner page: `api/...` (relative, as in the old app) goes to `/api/...` with the headers of the
 * Laravel API; everything else (data and blob URLs of drawings, vendor files) goes as it is.
 */
async function plannerFetch(input: RequestInfo | URL, init: RequestInit = {}): Promise<Response> {
  if (typeof input !== 'string' || !input.startsWith('api/')) return nativeFetch(input, init)
  const method = (init.method ?? 'GET').toUpperCase()
  const headers = new Headers(init.headers)
  headers.set('Accept', 'application/json')
  headers.set('X-Requested-With', 'XMLHttpRequest')
  if (method !== 'GET' && method !== 'HEAD') headers.set('X-XSRF-TOKEN', await csrfToken())
  return nativeFetch(`/${input}`, { ...init, method, headers, credentials: 'same-origin' })
}

/** Dutch text for an HTTP status without its own message (same texts as the old app). */
function statusMessage(status: number): string {
  if (status === 401) return 'Je bent niet (meer) ingelogd. Log opnieuw in en probeer het nog eens.'
  if (status === 403) return 'Je hebt hier geen rechten voor.'
  if (status === 404) return 'Niet gevonden: het item bestaat niet (meer) of hoort bij een andere omgeving.'
  if (status === 409) return 'Dit kan nu niet, omdat het item intussen is gewijzigd. Vernieuw de pagina en probeer het opnieuw.'
  if (status === 413) return 'Wat je verstuurt is te groot.'
  if (status === 422) return 'De invoer klopt niet.'
  if (status === 429) return 'Te veel verzoeken achter elkaar. Wacht even en probeer het opnieuw.'
  if (status >= 500) return 'Er ging iets mis op de server. Probeer het later opnieuw.'
  return status === 0 ? 'Geen verbinding met de server.' : `Fout ${String(status)}.`
}

/** Reads the session once; null without a session, an error when the server gives no usable answer. Sends to sign in or 2FA setup where the SPA would. */
async function loadMe(): Promise<OldMe | null> {
  const response = await nativeFetch('/api/me', { credentials: 'same-origin', headers: { Accept: 'application/json' }, cache: 'no-store' })
  if (response.status === 401) {
    if (!drawingWithoutAccount) window.location.replace(`/app/inloggen?terug=${encodeURIComponent(`/beregening/${window.location.search}`)}`)
    return null
  }
  if (!response.ok) throw new Error(statusMessage(response.status))
  const me = (await response.json()) as Me
  if (me.two_factor_missing) {
    window.location.replace('/app/beveiliging')
    return null
  }
  if (!me.rights.includes('plannen.inzien')) {
    window.location.replace('/app/')
    return null
  }
  if (me.role?.kind !== 'klant') mountPlannerNav({ id: me.id, rights: me.rights, modules: me.modules, news_unread: me.news_unread })
  return { user: { id: me.id, name: me.name, displayName: me.name, email: me.email }, rights: me.rights, shop: plannerShopOf(me.modules) }
}

/** Whether the organisation keeps the drawing of an approved plan (measuring corpus); only asked of someone who may approve. */
async function loadCorpusFlag(me: OldMe | null): Promise<boolean> {
  if (me === null || !me.rights.includes('plannen.goedkeuren')) return false
  try {
    const response = await plannerFetch('api/plan/status', { cache: 'no-store' })
    return response.ok && ((await response.json()) as { corpus?: boolean }).corpus === true
  } catch {
    return false
  }
}

/**
 * Gives elements with `data-bg` their colour through the CSSOM. The old code wrote
 * `style="background:…"` in HTML strings; the planner CSP (`style-src 'self'`) blocks
 * that, while `element.style` from script stays allowed.
 * @param root part of the page to scan
 */
function applyBackgrounds(root: ParentNode): void {
  for (const element of root.querySelectorAll<HTMLElement>('[data-bg]')) {
    const colour = element.dataset.bg ?? ''
    if (element.style.background !== colour) element.style.background = colour
  }
}

/** Keeps `data-bg` colours applied when the old code redraws parts of the page. */
function watchBackgrounds(): void {
  applyBackgrounds(document)
  new MutationObserver((mutations) => {
    for (const mutation of mutations) {
      for (const node of mutation.addedNodes) {
        if (node instanceof HTMLElement) {
          if (node.dataset.bg !== undefined) applyBackgrounds(node.parentElement ?? node)
          else applyBackgrounds(node)
        }
      }
    }
  }).observe(document.body, { childList: true, subtree: true })
}

/** Puts the helpers of the old app on `window` and starts the planner. */
async function start(): Promise<void> {
  window.fetch = plannerFetch
  const me = drawingWithoutAccount ? null : await loadMe()
  if (!drawingWithoutAccount && me === null) return
  if (drawingWithoutAccount) document.body.classList.add('anon')
  // A visitor on a phone gets the steps in front of the drawing screen (Melding: TAK-0550).
  const steps = drawingWithoutAccount && window.matchMedia('(max-width: 760px)').matches
  if (steps) document.body.classList.add('guest-steps')
  const corpus = loadCorpusFlag(me)
  window.AquatechEnv = { storageSuffix: () => '' }
  window.AquatechCaptcha = { token: captchaToken }
  window.AquatechCommon = {
    /** Same request once per page, as in the old app. */
    getJson: (path: string): Promise<unknown> => Promise.resolve(path === 'api/me' ? me : path === 'api/config' ? corpus.then((planCorpus) => ({ shop: me?.shop ?? null, planCorpus })) : null),
    ownerOf: (session: OldMe | null): string | null => (session === null ? null : `${session.user.id}@`),
    excel: (): Promise<unknown> => loadExcel().catch(() => null),
    statusMessage,
    /** The questions of the planner, in the app's own dialog (Melding: TAK-0453). */
    askConfirm,
    askText,
  }
  watchBackgrounds()
  for (const install of INSTALLERS) install(window)
  if (!steps) return
  try {
    (await import('./guest')).mountGuestPlanner()
  } catch {
    // The steps did not load: the drawing screen itself still works.
    document.body.classList.remove('guest-steps')
  }
}

/** The planner cannot start (server busy with an update, no connection): say so, with a button to try again. */
function showStartError(error: unknown): void {
  const box = document.createElement('div')
  box.className = 'start-error'
  box.setAttribute('role', 'alert')
  const text = document.createElement('p')
  // A failed fetch is a TypeError with an English text of the browser.
  text.textContent = `De planner kan nu niet starten. ${error instanceof TypeError || !(error instanceof Error) ? statusMessage(0) : error.message}`
  const button = document.createElement('button')
  button.type = 'button'
  button.className = 'btn primary'
  button.textContent = 'Opnieuw proberen'
  button.addEventListener('click', () => { window.location.reload() })
  box.append(text, button)
  document.querySelector('main')?.replaceChildren(box)
}

start().catch(showStartError)
