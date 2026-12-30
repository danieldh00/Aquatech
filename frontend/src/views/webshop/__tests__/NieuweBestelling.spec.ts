import { flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

import { stubDialogMethods } from '@/__tests__/dialog-stub'
import { ApiError } from '@/api/errors'
import type { ClassQuote } from '@/api/shippingClasses'

import NieuweBestellingView from '../NieuweBestellingView.vue'

const manual = vi.hoisted(() => ({ fetchReorder: vi.fn(), priceEntry: vi.fn(), confirmEntry: vi.fn(), fetchOrderDraft: vi.fn(), parseEntryForm: vi.fn(), saveOrderDraft: vi.fn(), searchEntryCustomers: vi.fn() }))
const push = vi.hoisted(() => vi.fn())
const query = vi.hoisted((): { current: Record<string, string> } => ({ current: { concept: 'draft' } }))
/** The guard of the screen, as the router calls it on leaving. */
const leave = vi.hoisted(() => ({ guard: null as null | ((to: { path: string }, from: { path: string }) => boolean | Promise<boolean>) }))
const calculateClassShipping = vi.hoisted(() => vi.fn())

vi.mock('@/api/manualOrders', async (importOriginal) => ({ ...(await importOriginal<typeof import('@/api/manualOrders')>()), ...manual }))
vi.mock('@/api/shippingClasses', async (importOriginal) => ({ ...(await importOriginal<typeof import('@/api/shippingClasses')>()), calculateClassShipping }))
vi.mock('vue-router', async (importOriginal) => ({
  ...(await importOriginal<typeof import('vue-router')>()),
  useRoute: () => ({ query: query.current }),
  useRouter: () => ({
    push,
    beforeEach: (guard: NonNullable<typeof leave.guard>) => { leave.guard = guard; return () => {} },
    afterEach: () => () => {},
    onError: () => () => {},
  }),
}))

const form = {
  customer: { id: 'c1', name: 'Tuin BV', email: null, phone: null, contact: null, vat_number: null, vat_valid: false, payment_days: null, address: { street: 'Dorpsstraat', house_number: '1', postcode: '8071AA', city: 'Nunspeet', country: 'NL' } },
  source: 'whatsapp', customer_reference: '', contact_person: '', source_message: '', internal_note: '', desired_on: '', shipping_method: 'dpd', shipping_cost: '',
  vat_shift: false, send_confirmation: true, street: 'Dorpsstraat', house_number: '1', postcode: '8071AA', city: 'Nunspeet', country: 'NL',
  lines: [{ key: 1, code: 'KOP-25', name: 'Koppeling', qty: '1', price: '', vat_rate: '21' }],
}

/** The answer of the server to a price question: one line of 10,00 and the shipping that was asked. */
function priced(input: { shipping_excl_cents: number }): object {
  return {
    business: true,
    lines: [{ code: 'KOP-25', article_id: null, name: 'Koppeling', unit: 'st', qty: 1, vat_rate: 21, unit_excl_cents: 1000, unit_incl_cents: 1210, line_excl_cents: 1000, line_incl_cents: 1210, list_excl_cents: 1000, overridden: false, price_source: null, available: 5, backorder: 0 }],
    totals: { excl_cents: 1000 + input.shipping_excl_cents, vat_cents: 0, incl_cents: 1000 + input.shipping_excl_cents, shipping_excl_cents: input.shipping_excl_cents, shipping_vat_cents: 0, by_rate: [] },
  }
}

const quote = { active: true, class: null, rate_cents: 750, free_from_cents: null, free: false, remaining_cents: null, shipping_excl_cents: 750, island: null, island_surcharge_cents: 0, total_excl_cents: 750, delivery_possible: true, blocked_reason: null, blocked_articles: [] } satisfies ClassQuote

function confirmButton(wrapper: VueWrapper): HTMLButtonElement {
  const found = wrapper.findAll('button').find((button) => button.text() === 'Bestelling bevestigen')
  if (found === undefined) throw new Error('No confirm button')
  return found.element
}

async function open(): Promise<VueWrapper> {
  const wrapper = mount(NieuweBestellingView, { global: { stubs: { SalesTabs: true } } })
  await flushPromises()
  await vi.advanceTimersByTimeAsync(400)
  await flushPromises()
  return wrapper
}

describe('NieuweBestellingView', () => {
  beforeEach(() => {
    vi.useFakeTimers()
    query.current = { concept: 'draft' }
    manual.fetchOrderDraft.mockReset().mockResolvedValue({ id: 'draft', data: {} })
    manual.parseEntryForm.mockReset().mockReturnValue(structuredClone(form))
    manual.priceEntry.mockReset().mockImplementation((input: { shipping_excl_cents: number }) => Promise.resolve(priced(input)))
    calculateClassShipping.mockReset()
  })
  afterEach(() => {
    vi.useRealTimers()
  })

  it('fills in the form from an earlier order, without what can no longer be ordered (Melding: TAK-0544)', async () => {
    query.current = { van: 'earlier' }
    calculateClassShipping.mockResolvedValue(quote)
    manual.fetchReorder.mockResolvedValue({
      number: 'VO-2026-0007', customer: form.customer, shipping_method: 'dpd', address: { name: 'Tuin BV', company: null, street: 'Werfweg', house_number: '9', postcode: '3845LA', city: 'Harderwijk', country: 'NL' },
      lines: [{ code: 'KOP-25', name: 'Koppeling', qty: 5 }, { name: 'Zaagwerk', qty: 1, unit_excl_cents: 1500, vat_rate: 21 }],
      gone: [{ code: 'PIJP-32', name: 'Pijp', qty: 4 }],
    })
    const wrapper = await open()
    expect(manual.fetchReorder).toHaveBeenCalledWith('earlier')
    expect(wrapper.text()).toContain('Overgenomen van bestelling VO-2026-0007')
    expect(wrapper.text()).toContain('4 × PIJP-32 Pijp')
    // The article is asked without a price: the customer pays today's.
    expect(manual.priceEntry).toHaveBeenLastCalledWith(expect.objectContaining({
      customer_id: 'c1', shipping_method: 'dpd',
      lines: [{ code: 'KOP-25', qty: 5, unit_excl_cents: null }, { name: 'Zaagwerk', qty: 1, unit_excl_cents: 1500, vat_rate: 21 }],
    }))
    expect(wrapper.findAll('input').map((input) => input.element.value)).toContain('Werfweg')
  })

  it('blocks more than there is of a phased-out article (Melding: TAK-0589)', async () => {
    calculateClassShipping.mockResolvedValue(quote)
    manual.priceEntry.mockImplementation((input: { shipping_excl_cents: number }) => {
      const answer = priced(input) as { lines: object[] }
      return Promise.resolve({ ...answer, lines: [{ ...answer.lines[0], qty: 8, available: 5, backorder: 3, phase_out: true }] })
    })
    const wrapper = await open()
    await vi.advanceTimersByTimeAsync(400)
    await flushPromises()
    expect(wrapper.text()).toContain('KOP-25 (nog 5): uitlopend en wordt niet meer besteld. Verlaag het aantal.')
    expect(wrapper.text()).toContain('uitlopend, nog 5 vrij')
    expect(confirmButton(wrapper).disabled).toBe(true)
  })

  it('confirms only once the shipping cost is in the price on the screen', async () => {
    let answer: (quote: ClassQuote) => void = () => {}
    calculateClassShipping.mockReturnValue(new Promise<ClassQuote>((resolve) => { answer = resolve }))
    const wrapper = await open()
    // The first price has no shipping yet and its cost is still being calculated.
    expect(manual.priceEntry).toHaveBeenCalledTimes(1)
    expect(confirmButton(wrapper).disabled).toBe(true)

    // The cost is known, but the total on the screen is still that of before.
    answer(quote)
    await flushPromises()
    expect(confirmButton(wrapper).disabled).toBe(true)

    await vi.advanceTimersByTimeAsync(400)
    await flushPromises()
    expect(manual.priceEntry).toHaveBeenLastCalledWith(expect.objectContaining({ shipping_excl_cents: 750 }))
    expect(confirmButton(wrapper).disabled).toBe(false)
  })

  it('asks for a shipping amount when it could not be calculated', async () => {
    calculateClassShipping.mockRejectedValue(new Error('offline'))
    const wrapper = await open()
    expect(confirmButton(wrapper).disabled).toBe(true)
  })

  function press(wrapper: VueWrapper, text: string): Promise<void> {
    return wrapper.findAll('button').find((button) => button.text() === text)?.trigger('click') ?? Promise.reject(new Error(`No button ${text}`))
  }

  it('sends the same key when confirming again after a lost answer (Melding: TAK-0529)', async () => {
    calculateClassShipping.mockResolvedValue({ ...quote, active: false })
    manual.confirmEntry.mockReset().mockRejectedValueOnce(new ApiError('offline', 0, 'Geen verbinding.')).mockResolvedValue({ id: 'o1', number: 'VO-1', shortages: [] })
    const wrapper = await open()
    await press(wrapper, 'Bestelling bevestigen')
    await flushPromises()
    await press(wrapper, 'Bestelling bevestigen')
    await flushPromises()
    const keys = manual.confirmEntry.mock.calls.map((call: unknown[]) => call[2])
    expect(keys).toHaveLength(2)
    expect(keys[0]).toMatch(/^[0-9a-f-]{36}$/)
    expect(keys[1]).toBe(keys[0])
    expect(push).toHaveBeenCalledWith({ name: 'order', params: { id: 'o1' } })
  })

  it('clears the contact person and the shifted VAT of the previous customer (Melding: TAK-0529)', async () => {
    calculateClassShipping.mockResolvedValue({ ...quote, active: false })
    manual.parseEntryForm.mockReturnValue(structuredClone({ ...form, customer: { ...form.customer, contact: 'Piet' }, contact_person: 'Piet', vat_shift: true }))
    const second = { ...form.customer, id: 'c2', name: 'Jan Tuin', contact: 'Jan' }
    manual.searchEntryCustomers.mockResolvedValue([second])
    const wrapper = await open()
    await press(wrapper, 'Andere klant')
    await wrapper.get('input[type="search"]').setValue('jan')
    await vi.advanceTimersByTimeAsync(400)
    await flushPromises()
    await wrapper.get('.ne-hits button').trigger('click')
    await vi.advanceTimersByTimeAsync(400)
    await flushPromises()
    expect(manual.priceEntry).toHaveBeenLastCalledWith(expect.objectContaining({ customer_id: 'c2', vat_shift: false }))
    expect(wrapper.findAll('input').map((input) => input.element.value)).toContain('Jan')
    expect(wrapper.findAll('input').map((input) => input.element.value)).not.toContain('Piet')
  })

  it('asks before leaving and can save the concept first (Melding: TAK-0529)', async () => {
    const restore = stubDialogMethods()
    calculateClassShipping.mockResolvedValue(quote)
    manual.saveOrderDraft.mockResolvedValue({ id: 'draft' })
    const wrapper = await open()
    // The shipping cost the classes filled in is not something the employee typed.
    expect(leave.guard?.({ path: '/bestellingen' }, { path: '/bestellingen/nieuw' })).toBe(true)
    await wrapper.get('input[aria-label="Aantal"]').setValue('4')
    const answer = leave.guard?.({ path: '/bestellingen' }, { path: '/bestellingen/nieuw' })
    await flushPromises()
    expect(wrapper.get('dialog').text()).toContain('Nieuwe bestelling')
    await wrapper.findAll('dialog button').find((button) => button.text() === 'Opslaan als concept')?.trigger('click')
    await flushPromises()
    expect(manual.saveOrderDraft).toHaveBeenCalledOnce()
    await expect(answer).resolves.toBe(true)
    restore()
  })
})
