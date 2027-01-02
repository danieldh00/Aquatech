import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { stubDialogMethods } from '@/__tests__/dialog-stub'
import { fakeApi, owner, stubFetch } from '@/__tests__/fake-api'
import { paymentLabel } from '@/api/webshop'
import { refreshSession, resetSessionForTests } from '@/session'

import OrderPrepayment from '../OrderPrepayment.vue'
import OrderReturnEntry from '../OrderReturnEntry.vue'
import OrderTerms from '../OrderTerms.vue'
import RetourInstellingenView from '../RetourInstellingenView.vue'

const ORDER_ID = '0193a1c2-7d4e-7f00-8a00-0000000000a1'
const LINE_ID = '0193a1c2-7d4e-7f00-8a00-0000000000b1'
const RETURNS = `/api/webshop/orders/${ORDER_ID}/returns`

const webReturn = {
  id: '0193a1c2-7d4e-7f00-8a00-0000000000d1', order_id: ORDER_ID, number: 'WEB-2026-0001-R1', status: 'aangevraagd', reason: 'defect', note: null, decision_note: null,
  restocked: null, decided_at: null, completed_at: null, created_at: '2026-12-12T10:00:00+00:00', entered_by: 'Anna', lines: [],
}
const enterable = { lines: [{ line_id: LINE_ID, code: 'SPR-1', name: 'Sproeier', unit: 'st', shipped: 3, returnable: 2 }], reasons: ['verkeerd', 'defect'], returns: [] }

function sent(fetchSpy: ReturnType<typeof vi.spyOn>, method: string): unknown {
  const call = (fetchSpy.mock.calls as [string, RequestInit | undefined][]).find(([, init]) => init?.method === method)
  const body = call?.[1]?.body
  return typeof body === 'string' ? JSON.parse(body) : null
}

function button(wrapper: ReturnType<typeof mount>, text: string) {
  const found = wrapper.findAll('button').find((candidate) => candidate.text() === text)
  if (found === undefined) throw new Error(`button "${text}" not found`)
  return found
}

describe('order blocks for returns, prepayment and terms', () => {
  let restoreDialog: () => void
  const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/', component: { render: () => null } }, { path: '/retouren/:id', name: 'return', component: { render: () => null } }] })

  beforeEach(async () => {
    resetSessionForTests()
    await refreshSession(fakeApi({ 'GET /api/me': [200, owner] }))
    restoreDialog = stubDialogMethods()
  })

  afterEach(() => {
    vi.unstubAllGlobals()
    vi.restoreAllMocks()
    restoreDialog()
    document.body.innerHTML = ''
  })

  it('enters a return for delivered pieces and refuses more than can come back', async () => {
    stubFetch({ [`GET ${RETURNS}`]: [200, enterable], [`POST ${RETURNS}`]: [201, { return: webReturn }] })
    const fetchSpy = vi.spyOn(globalThis, 'fetch')
    const wrapper = mount(OrderReturnEntry, { props: { orderId: ORDER_ID }, attachTo: document.body, global: { plugins: [router] } })
    await flushPromises()
    await button(wrapper, 'Retour invoeren').trigger('click')
    await wrapper.get('input[inputmode="numeric"]').setValue('3')
    await wrapper.get('select').setValue('defect')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(sent(fetchSpy, 'POST')).toBeNull()
    expect(wrapper.text()).toContain('hoogstens wat nog retour kan')

    await wrapper.get('input[inputmode="numeric"]').setValue('2')
    await wrapper.get('textarea').setValue('Lekt')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(sent(fetchSpy, 'POST')).toEqual({ lines: [{ line_id: LINE_ID, qty: 2 }], reason: 'defect', note: 'Lekt' })
    expect(wrapper.find('form').exists()).toBe(false)
  })

  it('shows earlier returns with who entered them, and nothing at all without returns or delivered pieces', async () => {
    stubFetch({ [`GET ${RETURNS}`]: [200, { ...enterable, lines: [], returns: [webReturn] }] })
    const wrapper = mount(OrderReturnEntry, { props: { orderId: ORDER_ID }, global: { plugins: [router] } })
    await flushPromises()
    expect(wrapper.text()).toContain('ingevoerd door Anna')
    expect(wrapper.text()).not.toContain('Retour invoeren')

    stubFetch({ [`GET ${RETURNS}`]: [200, { ...enterable, lines: [] }] })
    const empty = mount(OrderReturnEntry, { props: { orderId: ORDER_ID }, global: { plugins: [router] } })
    await flushPromises()
    expect(empty.text()).toBe('')
  })

  it('registers a bank payment only after a second click', async () => {
    stubFetch({ [`POST /api/webshop/orders/${ORDER_ID}/payment-received`]: [409, { message: 'Deze bestelling is al betaald.', code: 'already_paid' }] })
    const fetchSpy = vi.spyOn(globalThis, 'fetch')
    const wrapper = mount(OrderPrepayment, { props: { orderId: ORDER_ID, prepayment: { due_cents: 12100, covered: false, registered_by: null }, open: true } })
    expect(wrapper.text()).toContain('121,00')
    await button(wrapper, 'Betaling ontvangen').trigger('click')
    expect(fetchSpy).not.toHaveBeenCalled()
    await button(wrapper, 'Ja, betaling ontvangen').trigger('click')
    await flushPromises()
    expect(fetchSpy).toHaveBeenCalledTimes(1)
    expect(sent(fetchSpy, 'POST')).toEqual({ due_cents: 12100 })
    expect(wrapper.text()).toContain('Deze bestelling is al betaald.')
    expect(wrapper.emitted('registered')).toBeUndefined()
  })

  it('offers no registering to an employee who may not see the amount', () => {
    const wrapper = mount(OrderPrepayment, { props: { orderId: ORDER_ID, prepayment: { due_cents: Number.NaN, covered: false, registered_by: null }, open: true } })
    expect(wrapper.text()).toContain('alleen als je bedragen mag zien')
    expect(wrapper.find('button').exists()).toBe(false)
  })

  it('says that the deposit covers the order', () => {
    const wrapper = mount(OrderPrepayment, { props: { orderId: ORDER_ID, prepayment: { due_cents: 0, covered: false, registered_by: null }, open: true } })
    expect(wrapper.text()).toContain('De aanbetaling dekt deze bestelling')
  })

  it('names who registered the payment', () => {
    const wrapper = mount(OrderPrepayment, { props: { orderId: ORDER_ID, prepayment: { due_cents: 0, covered: false, registered_by: 'Anna' }, open: false } })
    expect(wrapper.text()).toContain('Bankbetaling geregistreerd door Anna')
    expect(wrapper.find('button').exists()).toBe(false)
  })

  it('shows the agreed texts as plain text', async () => {
    stubFetch({ [`GET /api/webshop/orders/${ORDER_ID}/terms`]: [200, { number: 3, since: '2026-12-01T10:00:00+00:00', texts: [{ title: 'Algemene voorwaarden', text: 'Regel 1\n<b>Regel 2</b>' }] }] })
    const wrapper = mount(OrderTerms, { props: { orderId: ORDER_ID, terms: { accepted_at: '2026-12-12T10:00:00+00:00', version: 3 } }, attachTo: document.body })
    expect(wrapper.text()).toContain('versie 3')
    await button(wrapper, 'Voorwaarden bekijken').trigger('click')
    await flushPromises()
    expect(document.body.textContent).toContain('<b>Regel 2</b>')
  })

  it('labels a sales order that is paid up front', () => {
    expect(paymentLabel({ payment_method: 'online', pay_status: 'open', source: 'telefoon' })).toBe('Vooraf betalen: Open')
    expect(paymentLabel({ payment_method: 'online', pay_status: 'betaald', source: 'webshop' })).toBe('Online: Betaald')
    expect(paymentLabel({ payment_method: 'online', pay_status: 'open', source: 'webshop', bank_transfer: true })).toBe('Vooraf betalen: Open')
    expect(paymentLabel({ payment_method: 'rekening', pay_status: null, source: 'telefoon' })).toBe('Op rekening')
  })

  it('saves the return period and never goes below 14 days', async () => {
    stubFetch({ 'GET /api/webshop/return-settings': [200, { returns: { cooling_off_days: 14, receipt_days: 5 } }], 'PUT /api/webshop/return-settings': [200, { returns: { cooling_off_days: 30, receipt_days: 3 } }] })
    const fetchSpy = vi.spyOn(globalThis, 'fetch')
    const wrapper = mount(RetourInstellingenView, { attachTo: document.body })
    await flushPromises()
    await wrapper.get('input[name="cooling_off_days"]').setValue('13')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(sent(fetchSpy, 'PUT')).toBeNull()
    expect(wrapper.text()).toContain('Korter dan 14 dagen mag niet')

    await wrapper.get('input[name="cooling_off_days"]').setValue('30')
    await wrapper.get('input[name="receipt_days"]').setValue('3')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(sent(fetchSpy, 'PUT')).toEqual({ cooling_off_days: 30, receipt_days: 3 })
    expect(wrapper.text()).toContain('De retourinstellingen zijn opgeslagen.')
  })
})
