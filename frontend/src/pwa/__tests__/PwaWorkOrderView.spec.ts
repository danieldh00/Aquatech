import { flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { defineComponent, h } from 'vue'
import { createMemoryHistory, createRouter } from 'vue-router'

import { signIn } from '@/__tests__/fake-api'
import { noConnection, serve } from '@/__tests__/json-server'
import { WORK_ORDER_ID as ID, workOrderDetail } from '@/__tests__/work-order-fixtures'

import { pwaActions } from '../in-pwa'
import { pwaRoutes } from '../router'
import PwaWorkOrderView from '../views/PwaWorkOrderView.vue'

vi.mock('@/utils/resize-image', () => ({ THUMB_SIDE: 320, resizedImage: (file: Blob) => Promise.resolve(file) }))

/** Booking on a weak connection: nothing twice and nothing typed lost (Melding: TAK-0393). */
const one = `/api/workorders/${ID}`

/** jsdom cannot draw: a button stands in for the pad, and its picture is a fixed one. */
const SignaturePad = defineComponent({
  emits: ['change'],
  setup(_props, { emit, expose }) {
    expose({ toBlob: () => Promise.resolve(new Blob(['handtekening'], { type: 'image/png' })), clear: () => undefined })
    return () => h('button', { 'data-test': 'sign', onClick: () => { emit('change', false) } })
  },
})

async function mountView(): Promise<VueWrapper> {
  const router = createRouter({ history: createMemoryHistory(), routes: pwaRoutes })
  await router.push('/')
  const wrapper = mount(PwaWorkOrderView, { props: { id: ID }, attachTo: document.body, global: { plugins: [router], stubs: { PwaSignaturePad: SignaturePad } } })
  await flushPromises()
  return wrapper
}

/** The first attempt fails on the server, the next ones succeed. Without a connection a booking waits: PwaOffline.spec.ts. */
const failed = (): Response => new Response('{}', { status: 500 })
function failedOnce(answer: unknown): () => unknown {
  let attempts = 0
  return () => (++attempts === 1 ? failed() : answer)
}

function formOf(wrapper: VueWrapper, button: string) {
  const form = wrapper.findAll('form').find((candidate) => candidate.text().includes(button))
  if (form === undefined) throw new Error(`form "${button}" not found`)
  return form
}

const base = { [`GET ${one}`]: () => workOrderDetail(), [`GET ${one}/photos`]: () => ({ data: [], max: 60, kinds: {} }) }
const material = { id: '0193a1c2-7d4e-7f00-8a00-0000000b0201', user_id: null, user_name: '', used_on: '2026-12-14', article_id: null, code: '', description: 'Slang', unit: 'st', quantity_hundredths: 200, unit_price_cents: null, vat_rate: null, note: '', editable: true }
const idsOf = (calls: { path: string; body: unknown }[], path: string) => calls.filter((call) => call.path === path).map((call) => (call.body as { client_id: string }).client_id)

describe('werkbon in the mobile app', () => {
  beforeEach(async () => { await signIn() })

  afterEach(() => {
    vi.unstubAllGlobals()
    localStorage.clear()
    document.body.innerHTML = ''
    pwaActions.value = []
  })

  it('goes to the error at the top of the screen when booking fails', async () => {
    serve({ ...base, [`POST ${one}/hours`]: failed })
    const wrapper = await mountView()
    const main = document.createElement('main')
    main.className = 'app-main'
    const scrollTo = vi.fn()
    main.scrollTo = scrollTo
    document.body.append(main)
    const form = formOf(wrapper, 'Uren boeken')
    const [start, end] = form.findAll('input[type="time"]')
    await start?.setValue('08:00')
    await end?.setValue('12:00')
    await form.trigger('submit')
    await flushPromises()
    expect(wrapper.find('[role="alert"]').exists()).toBe(true)
    expect(scrollTo).toHaveBeenCalledWith({ top: 0 })
  })

  it('shows what to prepare in the workshop and how long the job takes on site', async () => {
    const detail = workOrderDetail()
    const data = { ...detail.data, workshop_hours: 1.5, travel: { km_hundredths: 0, minutes_hundredths: 6000, installers: 1 }, materials: [{ ...detail.data.materials[0], prefab: true }] }
    serve({ ...base, [`GET ${one}`]: () => ({ ...detail, data }) })
    const wrapper = await mountView()
    expect(wrapper.text()).toContain('Voorbereiden in werkplaats (1,5 u)')
    expect(wrapper.text()).toContain('4 × Koppeling')
    expect(wrapper.text()).toMatch(/Op locatie\s*2,5 u/)
    expect(wrapper.text()).toMatch(/Totaal voor de planning\s*3,5 u/)
  })

  it('still shows why a step could not be saved after it loaded the steps again', async () => {
    const calls = serve({ ...base, [`PUT ${one}`]: noConnection })
    const wrapper = await mountView()
    await wrapper.get('input[type="checkbox"]').trigger('change')
    await flushPromises()
    expect(calls.filter((call) => call.path === one && call.method === 'GET')).toHaveLength(2)
    expect(wrapper.find('[role="alert"]').exists()).toBe(true)
  })

  it('keeps the typed report when hours are booked, and sends a retry with the same key', async () => {
    const calls = serve({ ...base, [`POST ${one}/hours`]: failedOnce(workOrderDetail().hours[0]) })
    const wrapper = await mountView()
    await wrapper.get('textarea').setValue('Kraan vervangen')
    const form = formOf(wrapper, 'Uren boeken')
    const [start, end] = form.findAll('input[type="time"]')
    await start?.setValue('08:00')
    await end?.setValue('12:00')
    await form.trigger('submit')
    await flushPromises()
    await form.trigger('submit')
    await flushPromises()
    expect(wrapper.text()).toContain('Uren geboekt.')
    expect(wrapper.get<HTMLTextAreaElement>('textarea').element.value).toBe('Kraan vervangen')

    // The same hours after a success are a new booking.
    await start?.setValue('08:00')
    await end?.setValue('12:00')
    await form.trigger('submit')
    await flushPromises()
    const ids = idsOf(calls, `${one}/hours`)
    expect(ids).toHaveLength(3)
    expect(ids[1]).toBe(ids[0])
    expect(ids[2]).not.toBe(ids[0])
  })

  it('keeps free material in the form when booking fails', async () => {
    const calls = serve({ ...base, [`POST ${one}/materials`]: failedOnce(material) })
    const wrapper = await mountView()
    const form = formOf(wrapper, 'Ander materiaal')
    const description = form.get<HTMLInputElement>('input[placeholder="Omschrijving"]')
    await description.setValue('Slang')
    await form.trigger('submit')
    await flushPromises()
    expect(description.element.value).toBe('Slang')
    await form.trigger('submit')
    await flushPromises()
    expect(description.element.value).toBe('')
    const ids = idsOf(calls, `${one}/materials`)
    expect(ids[1]).toBe(ids[0])
  })

  it('adds a photo with the same key after a lost answer', async () => {
    const calls = serve({ ...base, [`POST ${one}/photos`]: () => noConnection() })
    const wrapper = await mountView()
    const input = wrapper.get<HTMLInputElement>('input[type="file"]')
    const file = new File(['beeld'], 'foto.jpg', { type: 'image/jpeg', lastModified: 1 })
    for (let attempt = 0; attempt < 2; attempt++) {
      Object.defineProperty(input.element, 'files', { value: [file], configurable: true })
      Object.defineProperty(input.element, 'value', { value: '', writable: true, configurable: true })
      await input.trigger('change')
      await flushPromises()
    }
    const keys = calls.filter((call) => call.method === 'POST').map((call) => call.headers['Idempotency-Key'])
    expect(keys).toHaveLength(2)
    expect(keys[0]).toMatch(/^[0-9a-f-]{36}$/)
    expect(keys[1]).toBe(keys[0])
  })

  it('books travel time as travel time, and starts the next booking as work', async () => {
    const calls = serve({ ...base, [`POST ${one}/hours`]: () => ({ ...workOrderDetail().hours[0], kind: 'reistijd' }) })
    const wrapper = await mountView()
    const form = formOf(wrapper, 'Uren boeken')
    const kind = form.get<HTMLSelectElement>('select')
    const [start, end] = form.findAll('input[type="time"]')
    await kind.setValue('reistijd')
    await start?.setValue('07:00')
    await end?.setValue('08:00')
    await form.findAll('input').find((input) => input.attributes('inputmode') === 'numeric')?.setValue('15')
    await form.trigger('submit')
    await flushPromises()
    expect(calls.find((call) => call.method === 'POST')?.body).toMatchObject({ kind: 'reistijd', start_time: '07:00', end_time: '08:00', break_minutes: 15 })
    expect(kind.element.value).toBe('werk')
  })

  it('closes a signed work order, and a retry sends the signature only once (TAK-0547)', async () => {
    const closed = { ...workOrderDetail(), status: 'gereed' }
    const photo = { id: '0193a1c2-7d4e-7f00-8a00-0000000b0301', work_order_id: ID, kind: 'oplevering', caption: '', customer_visible: true, width: null, height: null, taken_at: null, created_at: null }
    const calls = serve({ ...base, [`POST ${one}/photos`]: () => photo, [`PUT ${one}`]: failedOnce(closed) })
    const wrapper = await mountView()
    const close = async (): Promise<void> => {
      pwaActions.value.find((action) => action.label === 'Afmelden')?.run?.()
      await flushPromises()
    }
    await wrapper.get('[data-test="sign"]').trigger('click')
    await close()
    expect(wrapper.get('[role="alert"]').text()).toContain('Vul de naam in van wie tekent.')
    expect(calls.filter((call) => call.method !== 'GET')).toHaveLength(0)

    const name = wrapper.findAll('label').find((label) => label.text().startsWith('Naam'))?.attributes('for') ?? ''
    await wrapper.get(`[id="${name}"]`).setValue('Jan Tuin')
    await wrapper.get('textarea').setValue('Kraan vervangen')
    await close()
    expect(wrapper.find('[role="alert"]').exists()).toBe(true)
    await close()
    expect(wrapper.text()).toContain('Werkbon afgemeld.')

    const uploads = calls.filter((call) => call.path === `${one}/photos` && call.method === 'POST')
    expect(uploads).toHaveLength(1)
    const sent = uploads[0]?.body as FormData
    expect(sent.get('kind')).toBe('oplevering')
    expect(sent.get('caption')).toBe('Handtekening voor akkoord: Jan Tuin')
    const puts = calls.filter((call) => call.method === 'PUT').map((call) => call.body)
    expect(puts).toHaveLength(2)
    expect(puts[1]).toMatchObject({ status: 'gereed', revision: 3, data: { report: { notes: 'Kraan vervangen', signed_by: 'Jan Tuin' } } })
  })
})
