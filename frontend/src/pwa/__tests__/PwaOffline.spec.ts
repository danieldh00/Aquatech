import { flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { stubDialogMethods } from '@/__tests__/dialog-stub'
import { owner, signIn } from '@/__tests__/fake-api'
import { noConnection, serve, type ServedCall } from '@/__tests__/json-server'
import { WORK_ORDER_ID as ID, workOrderDetail } from '@/__tests__/work-order-fixtures'
import { pending, sendPending } from '@/offline/pending'
import { queuedBookings } from '@/offline/werkorders-offline'
import { signOut } from '@/session'

import { pwaActions } from '../in-pwa'
import { pwaRoutes } from '../router'
import PwaConversationView from '../views/PwaConversationView.vue'
import PwaQuoteView from '../views/PwaQuoteView.vue'
import PwaWorkOrderView from '../views/PwaWorkOrderView.vue'

vi.mock('@/utils/resize-image', () => ({ THUMB_SIDE: 320, resizedImage: (file: Blob) => Promise.resolve(file) }))

/** The mobile app without a connection: nothing typed or booked is lost, nothing is booked twice (Melding: TAK-0542). */
const one = `/api/workorders/${ID}`
const hour = workOrderDetail().hours[0]
const own = { id: '0193a1c2-7d4e-7f00-8a00-0000000b0201', user_id: owner.id, user_name: 'Eigenaar', used_on: '2026-12-14', article_id: null, code: '', description: 'Slang', unit: 'st', quantity_hundredths: 200, unit_price_cents: null, vat_rate: null, note: '', editable: true }
const base = { [`GET ${one}`]: () => workOrderDetail(), [`GET ${one}/photos`]: () => ({ data: [], max: 60, kinds: {} }) }

const mounted: VueWrapper[] = []
async function open(view: Parameters<typeof mount>[0], path = '/', props: Record<string, unknown> = {}): Promise<VueWrapper> {
  const router = createRouter({ history: createMemoryHistory(), routes: pwaRoutes })
  await router.push(path)
  const wrapper = mount(view, { props, attachTo: document.body, global: { plugins: [router] } }) as VueWrapper
  mounted.push(wrapper)
  await flushPromises()
  return wrapper
}
const openWorkOrder = (): Promise<VueWrapper> => open(PwaWorkOrderView, '/', { id: ID })

/** The app is closed: the screen goes, what is on the device stays. */
const closeApp = (): void => { for (const wrapper of mounted.splice(0)) wrapper.unmount() }

const button = (wrapper: VueWrapper, text: string) => {
  const found = wrapper.findAll('button').find((candidate) => candidate.text().startsWith(text))
  if (found === undefined) throw new Error(`button "${text}" not found`)
  return found
}
const formOf = (wrapper: VueWrapper, text: string) => {
  const found = wrapper.findAll('form').find((candidate) => candidate.text().includes(text))
  if (found === undefined) throw new Error(`form "${text}" not found`)
  return found
}
const keysOf = (calls: ServedCall[], path: string) => calls.filter((call) => call.method === 'POST' && call.path === path).map((call) => (call.body as { client_id: string }).client_id)

let restoreDialog: () => void
beforeEach(async () => {
  localStorage.clear()
  restoreDialog = stubDialogMethods()
  await signIn()
})
afterEach(() => {
  closeApp()
  restoreDialog()
  vi.unstubAllGlobals()
  document.body.innerHTML = ''
})

async function bookPlannedHours(wrapper: VueWrapper): Promise<void> {
  await button(wrapper, 'Volgens planning').trigger('click')
  await formOf(wrapper, 'Uren boeken').trigger('submit')
  await flushPromises()
}

describe('booking without a connection', () => {
  it('keeps hours and material on the phone and books each once when the connection is back', async () => {
    const lost = serve({ ...base, [`POST ${one}/hours`]: noConnection, [`POST ${one}/materials`]: noConnection })
    const wrapper = await openWorkOrder()
    await bookPlannedHours(wrapper)
    expect(wrapper.text()).toContain('Bewaard op je telefoon')
    await button(wrapper, '4 st Koppeling').trigger('click')
    await flushPromises()
    expect(pending.bookings.map((booking) => booking.kind)).toEqual(['hours', 'material'])

    const calls = serve({ ...base, [`POST ${one}/hours`]: () => hour, [`POST ${one}/materials`]: () => own })
    await Promise.all([sendPending(), sendPending()])
    await sendPending()
    await flushPromises()
    // The same keys as the attempts that may have arrived after all, so the server knows them.
    expect(keysOf(calls, `${one}/hours`)).toEqual(keysOf(lost, `${one}/hours`))
    expect(keysOf(calls, `${one}/materials`)).toEqual(keysOf(lost, `${one}/materials`))
    expect(pending.bookings).toHaveLength(0)
    // The screen reads the work order again, so the lines are in the list.
    expect(calls.some((call) => call.method === 'GET' && call.path === one)).toBe(true)
  })

  it('leaves the typed hours in place when the phone cannot keep them', async () => {
    serve({ ...base, [`POST ${one}/hours`]: noConnection })
    const wrapper = await openWorkOrder()
    const full = vi.spyOn(Storage.prototype, 'setItem').mockImplementation(() => { throw new DOMException('full', 'QuotaExceededError') })
    await bookPlannedHours(wrapper)
    full.mockRestore()
    expect(wrapper.find('[role="alert"]').exists()).toBe(true)
    expect(wrapper.get<HTMLInputElement>('input[type="time"]').element.value).toBe('08:00')
    expect(queuedBookings(owner.id)).toHaveLength(0)
  })

  it('does not close a work order while a booking of it still waits', async () => {
    const calls = serve({ ...base, [`POST ${one}/hours`]: noConnection, [`PATCH ${one}`]: () => workOrderDetail({ status: 'gereed' }) })
    const wrapper = await openWorkOrder()
    await bookPlannedHours(wrapper)
    await formOf(wrapper, 'Werkbon afmelden').trigger('submit')
    await flushPromises()
    expect(wrapper.get('[role="alert"]').text()).toContain('Er wachten nog boekingen')
    expect(calls.some((call) => call.method === 'PATCH' || call.method === 'PUT')).toBe(false)
  })

  it('keeps a closed work order closed when an older answer arrives late', async () => {
    serve({ ...base, [`POST ${one}/hours`]: noConnection })
    const wrapper = await openWorkOrder()
    await bookPlannedHours(wrapper)
    // The booking is sent while closing: the screen reads the work order again and the photos of that take long.
    let answerPhotos = (): void => undefined
    let photoCalls = 0
    serve({
      ...base,
      [`POST ${one}/hours`]: () => hour,
      [`PUT ${one}`]: () => workOrderDetail({ status: 'gereed', revision: workOrderDetail().revision + 1 }),
      [`GET ${one}/photos`]: () => {
        const list = { data: [], max: 60, kinds: {} }
        return ++photoCalls > 1 ? list : new Promise((resolve) => { answerPhotos = () => { resolve(list) } })
      },
    })
    await formOf(wrapper, 'Werkbon afmelden').trigger('submit')
    await flushPromises()
    expect(wrapper.text()).toContain('Werkbon afgemeld.')
    answerPhotos()
    await flushPromises()
    expect(photoCalls).toBe(2)
    expect(wrapper.findAll('form').some((form) => form.text().includes('Werkbon afmelden'))).toBe(false)
  })

  it('shows the last copy of a work order that is opened without a connection', async () => {
    serve(base)
    await openWorkOrder()
    closeApp()
    serve({ [`GET ${one}`]: noConnection, [`GET ${one}/photos`]: noConnection })
    const wrapper = await openWorkOrder()
    expect(wrapper.text()).toContain('Geen verbinding: je ziet de laatst opgehaalde versie.')
    expect(wrapper.text()).toContain('WO-2026-0001')
  })
})

describe('hours and own lines', () => {
  it('fills the planned day and times with one button, and keeps a later day of the same work order', async () => {
    serve({ ...base, [`GET ${one}`]: () => workOrderDetail({ work_days: ['2026-12-14', '2026-12-15'] }) })
    const wrapper = await openWorkOrder()
    const date = wrapper.get<HTMLInputElement>('input[type="date"]')
    const times = () => wrapper.findAll<HTMLInputElement>('input[type="time"]').map((input) => input.element.value)
    await date.setValue('2026-12-01')
    await button(wrapper, 'Volgens planning').trigger('click')
    expect([date.element.value, ...times()]).toEqual(['2026-12-14', '08:00', '12:00'])
    await date.setValue('2026-12-15')
    await button(wrapper, 'Volgens planning').trigger('click')
    expect(date.element.value).toBe('2026-12-15')
  })

  it('takes back an own line after a question, and offers it for no other line', async () => {
    const other = { ...hour, id: '0193a1c2-7d4e-7f00-8a00-0000000b0102', user_id: '0193a1c2-7d4e-7f00-8a00-0000000000ff', user_name: 'Collega' }
    const calls = serve({ ...base, [`GET ${one}`]: () => workOrderDetail({ hours: [hour, other], materials: [own, { ...own, id: '0193a1c2-7d4e-7f00-8a00-0000000b0202', editable: false }] }), [`DELETE ${one}/hours/${hour?.id ?? ''}`]: () => new Response(null, { status: 204 }) })
    const wrapper = await openWorkOrder()
    expect(wrapper.findAll('button').filter((candidate) => candidate.text() === 'Weghalen')).toHaveLength(2)
    const press = async (name: string): Promise<void> => {
      await button(wrapper, 'Weghalen').trigger('click')
      ;[...document.querySelectorAll<HTMLButtonElement>('dialog[open] button')].find((entry) => entry.textContent.trim() === name)?.click()
      await flushPromises()
    }
    await press('Annuleren')
    expect(calls.some((call) => call.method === 'DELETE')).toBe(false)
    await press('Weghalen')
    expect(calls.filter((call) => call.method === 'DELETE').map((call) => call.path)).toEqual([`${one}/hours/${hour?.id ?? ''}`])
    expect(wrapper.text()).toContain('weggehaald')
  })
})

describe('drafts', () => {
  const notes = (wrapper: VueWrapper) => formOf(wrapper, 'Werkbon afmelden').get('textarea')

  it('gives the typed report back after the app was closed, until it is wiped', async () => {
    serve(base)
    await notes(await openWorkOrder()).setValue('Klep vervangen')
    closeApp()
    const again = await openWorkOrder()
    expect(notes(again).element.value).toBe('Klep vervangen')
    expect(again.text()).toMatch(/Concept van \d\d:\d\d hersteld/)
    await button(again, 'Wissen').trigger('click')
    expect(notes(again).element.value).toBe('')
    closeApp()
    expect((await openWorkOrder()).text()).not.toContain('hersteld')
  })

  it('has nothing left after signing out', async () => {
    serve({ ...base, 'POST /api/auth/logout': () => new Response(null, { status: 204 }) })
    const wrapper = await openWorkOrder()
    await notes(wrapper).setValue('Klep vervangen')
    await signOut()
    expect(Object.keys(localStorage).filter((key) => key.includes('concept'))).toEqual([])
  })

  it('saves a quote from a draft with the key of the attempt that lost its answer', async () => {
    const settings = {
      number_prefix: 'O', valid_days: 30, hourly_rate_cents: 6500, hourly_cost_cents: null, min_margin_bp: null, markup_bp: 0, vat_rate: 21, call_out_cents: 0,
      intro: null, terms: null, mail_subject: null, mail_text: null, deposit_invoice: true, title: 'Offerte', trade_title: 'Offerte', trade_intro: null, trade_terms: null,
      trade_mail_subject: null, trade_mail_text: null, terms_line: null, trade_terms_line: null, departure_address: '', km_rate_cents: null, travel_rate_cents: null, day_hours_hundredths: 800, installers_per_van: 2,
      default_installers: 1, travel_in_day: false, helpers: [],
    }
    const klant = '0193a1c2-7d4e-7f00-8a00-0000000000c1'
    const customer = { id: klant, name: 'Jan Tuin', company_name: null, contact: null, email: null, phone: null, address: null, payment_days: null, language: null, vat_number: null, vat_valid: false, quote_kind: 'installatie' }
    const routes = { 'GET /api/quotes/settings': () => settings, 'GET /api/quotes/customers': () => ({ data: [customer] }), 'POST /api/quotes': noConnection }
    const calls = serve(routes)
    const path = `/offerte?klant=${klant}&naam=Jan%20Tuin`
    const wrapper = await open(PwaQuoteView, path)
    await formOf(wrapper, 'Uren arbeid').get('input').setValue('3')
    await formOf(wrapper, 'Uren arbeid').trigger('submit')
    const save = async (): Promise<void> => {
      pwaActions.value.find((action) => action.label === 'Concept opslaan')?.run?.()
      await flushPromises()
    }
    await save()
    closeApp()

    const again = await open(PwaQuoteView, path)
    expect(again.text()).toContain('Jan Tuin')
    expect(again.text()).toContain('Arbeid')
    expect(again.text()).toContain('hersteld')
    await save()
    const sent = calls.filter((call) => call.path === '/api/quotes').map((call) => (call.body as { client_id?: string }).client_id ?? call.headers['Idempotency-Key'])
    expect(sent).toHaveLength(2)
    expect(sent[0]).toBeTruthy()
    expect(sent[1]).toBe(sent[0])

    // A quote that was started elsewhere does not turn up here.
    closeApp()
    expect((await open(PwaQuoteView, '/offerte')).text()).not.toContain('hersteld')
  })

  it('gives a conversation back, and asks before a shared message takes its place', async () => {
    serve({ 'POST /api/purchasing/conversations/recognize': () => ({ data: [] }) })
    const area = (wrapper: VueWrapper) => wrapper.get<HTMLTextAreaElement>('textarea').element.value
    await (await open(PwaConversationView, '/gesprek')).get('textarea').setValue('Gebeld over de pomp')
    closeApp()
    expect(area(await open(PwaConversationView, '/gesprek'))).toBe('Gebeld over de pomp')
    closeApp()

    const answer = async (name: string): Promise<VueWrapper> => {
      const wrapper = await open(PwaConversationView, '/gesprek?text=Levering%20vrijdag')
      ;[...document.querySelectorAll<HTMLButtonElement>('dialog[open] button')].find((entry) => entry.textContent.trim() === name)?.click()
      await flushPromises()
      return wrapper
    }
    expect(area(await answer('Eerste gesprek houden'))).toBe('Gebeld over de pomp')
    closeApp()
    expect(area(await answer('Vervangen'))).toBe('Levering vrijdag')
  })
})
