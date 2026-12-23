import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { stubFetch } from '@/__tests__/fake-api'

import GoPanel from '../GoPanel.vue'

const id = '0193a1c2-7d4e-7f00-8a00-0000000a0010'
const route = `/api/purchasing/transport-orders/${id}/go`
const party = { name: 'Jan Tuin', street: 'Dorpsstraat', house_number: '1', postcode: '8071AA', city: 'Nunspeet', country: 'NL', phone: '', email: '' }
const defaults = { service: 'overnight', pickup_on: '2026-12-21', pickup_from: '13:00', pickup_to: '17:00', instructions: '', consignor: party, consignee: party }
const open = {
  go: true, ready: true, test: true, reference: '', registered_at: null, service: 'overnight', services: [{ key: 'overnight', label: 'Overnight' }],
  pickup_on: null, pickup_from: '13:00', pickup_to: '17:00', status: '', status_text: '', status_at: null, has_label: false, cancellable: false, tracking_url: null, defaults,
}
const registered = { ...open, reference: '123456789012', status: 'aangemeld', status_text: 'Aangemeld bij GO!', has_label: true, cancellable: true, tracking_url: 'https://www.general-overnight.com/x', defaults: null }

/** Clicks the button with this exact text. */
async function click(wrapper: ReturnType<typeof mount>, text: string): Promise<void> {
  await wrapper.findAll('button').find((button) => button.text() === text)?.trigger('click')
  await flushPromises()
}

describe('GoPanel', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
  })

  it('shows nothing when the carrier is not GO!', async () => {
    stubFetch({ [`GET ${route}`]: [200, { ...open, go: false, defaults: null }] })
    const wrapper = mount(GoPanel, { props: { transportOrderId: id } })
    await flushPromises()
    expect(wrapper.text()).toBe('')
  })

  it('asks for a confirmation for oversize units and then shows the waybill', async () => {
    const bodies: unknown[] = []
    let answer: [number, unknown] = [409, { message: 'Te groot voor Overnight: Collo 1: gordelmaat 370 cm, max 300 cm. Bevestig om toch aan te melden.', code: 'go_oversize' }]
    stubFetch({ [`GET ${route}`]: [200, open] })
    const realFetch = globalThis.fetch
    vi.stubGlobal('fetch', (input: RequestInfo | URL, init?: RequestInit) => {
      if (init?.method === 'POST' && typeof init.body === 'string') {
        bodies.push(JSON.parse(init.body))
        return Promise.resolve(new Response(JSON.stringify(answer[1]), { status: answer[0] }))
      }
      return realFetch(input, init)
    })
    const wrapper = mount(GoPanel, { props: { transportOrderId: id } })
    await flushPromises()
    expect(wrapper.text()).toContain('testmodus')
    await wrapper.find('form').trigger('submit')
    await flushPromises()
    expect(wrapper.text()).toContain('gordelmaat 370 cm, max 300 cm')
    expect(bodies[0]).toMatchObject({ confirm_oversize: false, consignee: { postcode: '8071AA' } })
    answer = [200, registered]
    await click(wrapper, 'Toch aanmelden')
    expect(bodies[1]).toMatchObject({ confirm_oversize: true })
    expect(wrapper.text()).toContain('Vrachtbrief 123456789012')
    expect(wrapper.text()).toContain('Label printen')
    expect(wrapper.text()).toContain('Annuleren bij GO!')
  })

  it('tells the screen around it that the order was registered or cancelled at GO! (Melding: TAK-0438)', async () => {
    const routes: Parameters<typeof stubFetch>[0] = {
      [`GET ${route}`]: [200, open],
      [`POST ${route}/register`]: [200, registered],
      [`POST ${route}/cancel`]: [409, { message: 'Annuleren bij GO! kan niet meer.', code: 'go_too_late' }],
    }
    stubFetch(routes)
    const wrapper = mount(GoPanel, { props: { transportOrderId: id } })
    await flushPromises()
    await wrapper.find('form').trigger('submit')
    await flushPromises()
    expect(wrapper.emitted('changed')).toHaveLength(1)

    await click(wrapper, 'Annuleren bij GO!')
    expect(wrapper.text()).toContain('Annuleren bij GO! kan niet meer.')
    expect(wrapper.emitted('changed')).toHaveLength(1)

    routes[`POST ${route}/cancel`] = [200, { ...registered, status: 'geannuleerd', status_text: 'Geannuleerd bij GO!', cancellable: false }]
    await click(wrapper, 'Annuleren bij GO!')
    expect(wrapper.text()).toContain('Geannuleerd bij GO!')
    expect(wrapper.emitted('changed')).toHaveLength(2)
  })

  it('asks before calling GO! again after an unconfirmed attempt', async () => {
    const bodies: unknown[] = []
    let answer: [number, unknown] = [409, { message: 'Een eerdere aanmelding bij GO! is niet bevestigd.', code: 'go_pending' }]
    stubFetch({ [`GET ${route}`]: [200, open] })
    const realFetch = globalThis.fetch
    vi.stubGlobal('fetch', (input: RequestInfo | URL, init?: RequestInit) => {
      if (init?.method === 'POST' && typeof init.body === 'string') {
        bodies.push(JSON.parse(init.body))
        return Promise.resolve(new Response(JSON.stringify(answer[1]), { status: answer[0] }))
      }
      return realFetch(input, init)
    })
    const wrapper = mount(GoPanel, { props: { transportOrderId: id } })
    await flushPromises()
    await wrapper.find('form').trigger('submit')
    await flushPromises()
    expect(wrapper.text()).toContain('niet bevestigd')
    expect(bodies[0]).toMatchObject({ confirm_pending: false })
    answer = [200, registered]
    await click(wrapper, 'Toch opnieuw aanmelden')
    expect(bodies[1]).toMatchObject({ confirm_pending: true, confirm_oversize: false })
    expect(wrapper.text()).toContain('Vrachtbrief 123456789012')
  })

  it('asks again after a confirmed attempt failed: a confirmation counts once (Melding: TAK-0395)', async () => {
    const bodies: unknown[] = []
    const pending: [number, unknown] = [409, { message: 'Een eerdere aanmelding bij GO! is niet bevestigd.', code: 'go_pending' }]
    let answer = pending
    stubFetch({ [`GET ${route}`]: [200, open] })
    const realFetch = globalThis.fetch
    vi.stubGlobal('fetch', (input: RequestInfo | URL, init?: RequestInit) => {
      if (init?.method === 'POST' && typeof init.body === 'string') {
        bodies.push(JSON.parse(init.body))
        return Promise.resolve(new Response(JSON.stringify(answer[1]), { status: answer[0] }))
      }
      return realFetch(input, init)
    })
    const wrapper = mount(GoPanel, { props: { transportOrderId: id } })
    await flushPromises()
    await wrapper.find('form').trigger('submit')
    await flushPromises()
    answer = [502, { message: 'GO! gaf geen antwoord.' }]
    await click(wrapper, 'Toch opnieuw aanmelden')
    answer = pending
    await wrapper.find('form').trigger('submit')
    await flushPromises()
    expect(bodies[1]).toMatchObject({ confirm_pending: true })
    expect(bodies[2]).toMatchObject({ confirm_pending: false, confirm_oversize: false })
    expect(wrapper.text()).toContain('niet bevestigd')
  })
})
