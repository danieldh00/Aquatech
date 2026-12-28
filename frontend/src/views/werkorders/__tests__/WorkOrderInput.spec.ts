import { flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { stubDialogMethods } from '@/__tests__/dialog-stub'
import { owner, signIn } from '@/__tests__/fake-api'
import { noConnection, serve } from '@/__tests__/json-server'
import { WORK_ORDER_ID as ID, workOrderDetail } from '@/__tests__/work-order-fixtures'
import { refreshPending, sendPending } from '@/offline/pending'
import { enqueueBooking } from '@/offline/werkorders-offline'

import WerkorderView from '../WerkorderView.vue'

/** What is typed on a work order survives the other actions of the screen, and errors show where the user is (Melding: TAK-0390). */
const one = `/api/workorders/${ID}`
const SHARE = { active: true, url: 'https://example.com/afspraak#x', shared_at: null, viewed_at: null, sent_at: null, sent_to: null }
const PLAN = '0193a1c2-7d4e-7f00-8a00-0000000c0001'

async function mountView(): Promise<VueWrapper> {
  const empty = { render: () => null }
  const router = createRouter({ history: createMemoryHistory(), routes: [
    { path: '/werkorders', name: 'workorders', component: empty }, { path: '/werkorders/:id', name: 'workorder', component: empty },
    { path: '/offertes/:id', name: 'quote', component: empty }, { path: '/facturen/:id', name: 'invoice', component: empty },
  ] })
  await router.push(`/werkorders/${ID}`)
  const wrapper = mount(WerkorderView, { attachTo: document.body, global: { plugins: [router] } })
  await flushPromises()
  return wrapper
}

async function click(wrapper: VueWrapper, text: string): Promise<void> {
  const button = wrapper.findAll('button').find((candidate) => candidate.text() === text)
  if (button === undefined) throw new Error(`button "${text}" not found`)
  await button.trigger('click')
  await flushPromises()
}

async function menu(wrapper: VueWrapper, text: string): Promise<void> {
  await wrapper.get('button[aria-label="Meer acties"]').trigger('click')
  await click(wrapper, text)
}

/** The card Planning shows its form after Bewerken. */
async function editPlanning(wrapper: VueWrapper): Promise<void> {
  await wrapper.get('button[aria-label="Planning bewerken"]').trigger('click')
}
const plannedDate = (wrapper: VueWrapper) => wrapper.get<HTMLInputElement>('#planning input[type="date"]')

const statusOf = (wrapper: VueWrapper) => wrapper.get<HTMLSelectElement>('select[aria-label="Status"]')
const instructions = (wrapper: VueWrapper) => wrapper.get<HTMLTextAreaElement>('textarea[aria-label="Werkinstructies"]')

/** A server that keeps the work order: a PUT changes it and raises the revision. */
function workOrderServer(start: Record<string, unknown> = {}) {
  const state = { order: workOrderDetail(start) as Record<string, unknown> & { revision: number } }
  const save = (changes: Record<string, unknown>) => {
    const { data, ...rest } = changes
    state.order = { ...state.order, ...rest, data: { ...(state.order.data as object), ...(data as object | undefined) }, revision: state.order.revision + 1 }
    return state.order
  }
  return { state, save, routes: {
    [`GET ${one}`]: () => state.order,
    'GET /api/workorder-staff': () => ({ data: [] }),
    [`PUT ${one}`]: (call: { body: unknown }) => save(call.body as Record<string, unknown>),
  } }
}

describe('typed input on a work order', () => {
  let restoreDialog: () => void

  beforeEach(async () => {
    localStorage.clear()
    await signIn()
    restoreDialog = stubDialogMethods()
  })

  afterEach(() => {
    vi.unstubAllGlobals()
    restoreDialog()
    document.body.innerHTML = ''
  })

  it('shows the sum of the planned hours rounded, with a comma', async () => {
    const detail = workOrderDetail()
    const step = (id: string, hours: number) => ({ id, phase: 'uitvoering', title: id, details: '', hours, actual_hours: null, done: false })
    serve(workOrderServer({ data: { ...detail.data, steps: [step('s1', 0.5), step('s2', 0.42)] } }).routes)
    const wrapper = await mountView()
    expect(wrapper.text()).toContain('Gepland 0,92 u')
    expect(wrapper.text()).toContain('van 0,92 gepland')
  })

  it('takes over the status a ticked step brings, unless the user chose one', async () => {
    const server = workOrderServer()
    serve({ ...server.routes, [`PUT ${one}`]: (call) => server.save({ ...(call.body as object), status: 'bezig', status_label: 'Bezig' }) })
    const wrapper = await mountView()
    await wrapper.get('input[type="checkbox"]').setValue(true)
    await flushPromises()
    expect(statusOf(wrapper).element.value).toBe('bezig')

    server.state.order = workOrderDetail()
    const other = await mountView()
    await statusOf(other).setValue('gereed')
    await other.get('input[type="checkbox"]').setValue(true)
    await flushPromises()
    expect(statusOf(other).element.value).toBe('gereed')
  })

  it('saves the typed planning before it makes the link for the customer', async () => {
    const server = workOrderServer()
    const calls = serve({ ...server.routes, [`POST ${one}/share`]: () => server.save({ share: SHARE }) })
    const wrapper = await mountView()
    await editPlanning(wrapper)
    await plannedDate(wrapper).setValue('2026-12-21')
    await instructions(wrapper).setValue('Sleutel bij de buren.')
    await click(wrapper, 'Link maken')
    expect(calls.filter((call) => call.method !== 'GET').map((call) => `${call.method} ${call.path}`)).toEqual([`PUT ${one}`, `POST ${one}/share`])
    expect(server.state.order.planned_date).toBe('2026-12-21')
    expect(instructions(wrapper).element.value).toBe('Sleutel bij de buren.')

    // Nothing typed since: no second save.
    await click(wrapper, 'Link intrekken')
    expect(calls.filter((call) => call.method === 'PUT')).toHaveLength(1)
  })

  it('makes no link while a ticked step is still being saved', async () => {
    const server = workOrderServer()
    let finish: () => void = () => undefined
    const calls = serve({ ...server.routes, [`PUT ${one}`]: (call) => new Promise((resolve) => { finish = () => { resolve(server.save(call.body as Record<string, unknown>)) } }) })
    const wrapper = await mountView()
    await wrapper.get('input[type="checkbox"]').setValue(true)
    await editPlanning(wrapper)
    await plannedDate(wrapper).setValue('2026-12-21')
    await click(wrapper, 'Link maken')
    expect(calls.some((call) => call.method === 'POST')).toBe(false)
    expect(wrapper.get('.wo-appt-box').text()).toContain('Er wordt nog opgeslagen')
    finish()
    await flushPromises()
    expect(plannedDate(wrapper).element.value).toBe('2026-12-21')
  })

  it('makes no link when saving fails, and says why', async () => {
    const server = workOrderServer()
    const calls = serve({ ...server.routes, [`PUT ${one}`]: () => new Response(JSON.stringify({ message: 'Deze werkorder is intussen door iemand anders gewijzigd.', code: 'conflict' }), { status: 409 }) })
    const wrapper = await mountView()
    await editPlanning(wrapper)
    await plannedDate(wrapper).setValue('2026-12-21')
    await click(wrapper, 'Link maken')
    expect(calls.some((call) => call.method === 'POST')).toBe(false)
    expect(wrapper.get('.wo-appt-box').text()).toContain('Je wijzigingen zijn niet opgeslagen')
    expect(plannedDate(wrapper).element.value).toBe('2026-12-21')
  })

  it('writes the mail again when the planning changed after it was made', async () => {
    const server = workOrderServer({ share: SHARE })
    const calls = serve({
      ...server.routes,
      [`GET ${one}/appointment-mail`]: () => ({ to: 'klant@example.com', subject: 'Afspraak', text: `Op ${String(server.state.order.planned_date)}` }),
      [`POST ${one}/send`]: () => server.state.order,
    })
    const wrapper = await mountView()
    await click(wrapper, 'Afspraak naar de klant')
    await editPlanning(wrapper)
    await plannedDate(wrapper).setValue('2026-12-21')
    await wrapper.get('.wo-appt-box form').trigger('submit')
    await flushPromises()
    expect(calls.some((call) => call.path.endsWith('/send'))).toBe(false)
    expect(wrapper.get<HTMLTextAreaElement>('.wo-appt-box textarea').element.value).toBe('Op 2026-12-21')
    await wrapper.get('.wo-appt-box form').trigger('submit')
    await flushPromises()
    expect(calls.some((call) => call.path.endsWith('/send'))).toBe(true)
  })

  it('saves what is typed before the zones come from the plan again', async () => {
    const server = workOrderServer({ plan_id: PLAN, plan_title: 'Tuin' })
    serve({ ...server.routes, [`POST ${one}/rezones`]: () => ({ ...server.save({}), warnings: [] }) })
    const wrapper = await mountView()
    await instructions(wrapper).setValue('Nieuwe tekst')
    await menu(wrapper, 'Zones en afstelling opnieuw uit het plan')
    expect(server.state.order.instructions).toBe('Nieuwe tekst')
    expect(instructions(wrapper).element.value).toBe('Nieuwe tekst')
    expect(wrapper.text()).toContain('Zone-indeling bijgewerkt uit het plan.')
  })

  it('keeps what is typed when waiting bookings go out', async () => {
    const server = workOrderServer()
    serve({ ...server.routes, [`POST ${one}/hours`]: () => workOrderDetail().hours[0] })
    const wrapper = await mountView()
    await instructions(wrapper).setValue('Nog niet opgeslagen')
    enqueueBooking(owner.id, { kind: 'hours', clientId: crypto.randomUUID(), workOrderId: ID, workOrderNumber: 'WO-2026-0001', input: { work_date: '2026-12-14', minutes: 60, kind: 'werk' }, queuedAt: '2026-12-14T09:00:00Z' })
    refreshPending()
    await sendPending()
    await flushPromises()
    expect(instructions(wrapper).element.value).toBe('Nog niet opgeslagen')
  })

  it('shows a failed hours booking on the tab Uren', async () => {
    serve(workOrderServer().routes)
    const wrapper = await mountView()
    await wrapper.get('#wo-panel-hours').findAll('input').find((input) => input.attributes('placeholder') !== undefined || input.attributes('inputmode') === 'decimal')?.setValue('abc')
    await click(wrapper, 'Uren boeken')
    const alert = wrapper.findAll('[role="alert"], .ui-alert').find((candidate) => /niet gevonden|geldig aantal/i.test(candidate.text()))
    expect(alert?.element.closest('#wo-panel-material')).toBeNull()
    expect(alert).toBeDefined()
  })

  it('shows an error of the menu at the top of the screen', async () => {
    serve(workOrderServer({ plan_id: PLAN, plan_title: 'Tuin', invoices: null }).routes)
    const wrapper = await mountView()
    await menu(wrapper, 'Zones en afstelling opnieuw uit het plan')
    const top = wrapper.findAll('.wo-stack')[0]?.element.firstElementChild
    expect(top?.textContent).toContain('Niet gevonden.')
  })

  it('saves what is typed before the invoice is made, and passes the warnings on', async () => {
    const server = workOrderServer({ status: 'gereed', status_label: 'Gereed' })
    const calls = serve({ ...server.routes, [`POST ${one}/invoice`]: () => ({ invoice_id: PLAN, warnings: ['Geen uurtarief ingesteld.'] }) })
    const wrapper = await mountView()
    const push = vi.spyOn(wrapper.vm.$router, 'push')
    await instructions(wrapper).setValue('Extra put')
    const make = wrapper.findAll('button').find((candidate) => /factuur maken/i.test(candidate.text()))
    await make?.trigger('click')
    await flushPromises()
    expect(calls.filter((call) => call.method !== 'GET').map((call) => `${call.method} ${call.path}`)).toEqual([`PUT ${one}`, `POST ${one}/invoice`])
    expect(push).toHaveBeenCalledWith({ name: 'invoice', params: { id: PLAN }, state: { warnings: ['Geen uurtarief ingesteld.'] } })
  })

  it('makes no invoice when saving fails', async () => {
    const calls = serve({ ...workOrderServer({ status: 'gereed', status_label: 'Gereed' }).routes, [`PUT ${one}`]: noConnection })
    const wrapper = await mountView()
    await instructions(wrapper).setValue('Extra put')
    await wrapper.findAll('button').find((candidate) => /factuur maken/i.test(candidate.text()))?.trigger('click')
    await flushPromises()
    expect(calls.some((call) => call.method === 'POST')).toBe(false)
    expect(wrapper.text()).toContain('Je wijzigingen zijn niet opgeslagen')
  })

  it('saves what is typed before the page is printed', async () => {
    const server = workOrderServer()
    serve(server.routes)
    const print = vi.fn()
    vi.stubGlobal('print', print)
    const wrapper = await mountView()
    await instructions(wrapper).setValue('Hek op slot')
    await click(wrapper, 'Werkbon / PDF')
    expect(server.state.order.instructions).toBe('Hek op slot')
    expect(print).toHaveBeenCalledOnce()
  })

  it('books hours once when the first answer is lost at the server', async () => {
    let attempts = 0
    const calls = serve({ ...workOrderServer().routes, [`POST ${one}/hours`]: () => (++attempts === 1 ? new Response('{}', { status: 502 }) : workOrderDetail().hours[0]) })
    const wrapper = await mountView()
    const time = wrapper.get('#wo-panel-hours').findAll('input[type="time"]')
    await time[0]?.setValue('08:00')
    await time[1]?.setValue('12:00')
    await click(wrapper, 'Uren boeken')
    await click(wrapper, 'Uren boeken')
    const ids = calls.filter((call) => call.method === 'POST').map((call) => (call.body as { client_id: string }).client_id)
    expect(ids).toHaveLength(2)
    expect(ids[1]).toBe(ids[0])
  })

  it('says that hours are booked when only the refresh of the screen fails', async () => {
    const server = workOrderServer()
    let booked = false
    serve({ ...server.routes, [`GET ${one}`]: () => (booked ? noConnection() : server.state.order), [`POST ${one}/hours`]: () => { booked = true; return workOrderDetail().hours[0] } })
    const wrapper = await mountView()
    const time = wrapper.get('#wo-panel-hours').findAll<HTMLInputElement>('input[type="time"]')
    await time[0]?.setValue('08:00')
    await time[1]?.setValue('12:00')
    await click(wrapper, 'Uren boeken')
    expect(wrapper.text()).toContain('Verwerkt, maar het scherm kon niet worden ververst.')
    expect(time[0]?.element.value).toBe('')
  })

  it('keeps what is typed when the work order is loaded again after a conflict', async () => {
    const server = workOrderServer()
    let refuse = true
    serve({ ...server.routes, [`PUT ${one}`]: (call) => (refuse ? new Response(JSON.stringify({ message: 'Deze werkorder is intussen door iemand anders gewijzigd.', code: 'conflict' }), { status: 409 }) : server.save(call.body as Record<string, unknown>)) })
    const wrapper = await mountView()
    await instructions(wrapper).setValue('Mijn tekst')
    await editPlanning(wrapper)
    await plannedDate(wrapper).setValue('2026-12-21')
    const time = wrapper.get('#wo-panel-hours').findAll<HTMLInputElement>('input[type="time"]')
    await time[0]?.setValue('08:00')
    await wrapper.get('.wo-save button').trigger('click')
    await flushPromises()
    // The colleague changed another part.
    server.save({ site_notes: 'Hond los' })
    await click(wrapper, 'Opnieuw laden')
    expect(instructions(wrapper).element.value).toBe('Mijn tekst')
    expect(plannedDate(wrapper).element.value).toBe('2026-12-21')
    expect(time[0]?.element.value).toBe('08:00')
    expect(wrapper.get<HTMLTextAreaElement>('#locatie textarea').element.value).toBe('Hond los')
    expect(wrapper.text()).toContain('Wat je had ingevuld staat er nog.')

    refuse = false
    await wrapper.get('.wo-save button').trigger('click')
    await flushPromises()
    expect(server.state.order).toMatchObject({ instructions: 'Mijn tekst', planned_date: '2026-12-21', site_notes: 'Hond los' })
    expect(wrapper.text()).not.toContain('Wat je had ingevuld staat er nog.')
  })

  it('asks before leaving with hours that are typed but not booked, not after deleting', async () => {
    serve({ ...workOrderServer().routes, [`DELETE ${one}`]: () => ({ deleted: true }) })
    const wrapper = await mountView()
    await wrapper.get('#wo-panel-hours input[type="time"]').setValue('08:00')
    const left = wrapper.vm.$router.push('/werkorders')
    await flushPromises()
    expect(wrapper.text()).toContain('Uren en materiaalverbruik')
    await click(wrapper, 'Blijven')
    await left
    expect(wrapper.vm.$route.name).toBe('workorder')

    await menu(wrapper, 'Verwijderen')
    const confirm = wrapper.findAll('dialog[open] button').find((candidate) => /verwijderen/i.test(candidate.text()))
    await confirm?.trigger('click')
    await flushPromises()
    expect(wrapper.vm.$route.name).toBe('workorders')
  })

  it('reads the Meerwerk again only when it is needed, not after every save', async () => {
    const server = workOrderServer()
    const calls = serve(server.routes)
    const wrapper = await mountView()
    const reads = () => calls.filter((call) => call.path === `${one}/extras`).length
    expect(reads()).toBe(1)
    await instructions(wrapper).setValue('Hek op slot')
    await wrapper.get('.wo-save button').trigger('click')
    await flushPromises()
    expect(server.state.order.instructions).toBe('Hek op slot')
    expect(reads()).toBe(1)
  })

  it('makes no invoice while typed hours are not booked', async () => {
    const calls = serve({ ...workOrderServer({ status: 'gereed', status_label: 'Gereed' }).routes, [`POST ${one}/invoice`]: () => ({ invoice_id: PLAN, warnings: [] }) })
    const wrapper = await mountView()
    await wrapper.get('#wo-panel-hours input[type="time"]').setValue('08:00')
    await wrapper.findAll('button').find((candidate) => /factuur maken/i.test(candidate.text()))?.trigger('click')
    await flushPromises()
    expect(calls.some((call) => call.method === 'POST')).toBe(false)
    expect(wrapper.text()).toContain('Nog niet verwerkt: Uren en materiaalverbruik.')
  })
})
