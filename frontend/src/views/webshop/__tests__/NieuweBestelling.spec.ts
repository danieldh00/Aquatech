import { flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

import type { ClassQuote } from '@/api/shippingClasses'

import NieuweBestellingView from '../NieuweBestellingView.vue'

const manual = vi.hoisted(() => ({ priceEntry: vi.fn(), confirmEntry: vi.fn(), fetchOrderDraft: vi.fn(), parseEntryForm: vi.fn() }))
const calculateClassShipping = vi.hoisted(() => vi.fn())

vi.mock('@/api/manualOrders', async (importOriginal) => ({ ...(await importOriginal<typeof import('@/api/manualOrders')>()), ...manual }))
vi.mock('@/api/shippingClasses', async (importOriginal) => ({ ...(await importOriginal<typeof import('@/api/shippingClasses')>()), calculateClassShipping }))
vi.mock('vue-router', async (importOriginal) => ({
  ...(await importOriginal<typeof import('vue-router')>()),
  useRoute: () => ({ query: { concept: 'draft' } }),
  useRouter: () => ({ push: vi.fn() }),
}))

const form = {
  customer: { id: 'c1', name: 'Tuin BV', email: null, phone: null, contact: null, vat_number: null, vat_valid: false, payment_days: null, address: {} },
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
    manual.fetchOrderDraft.mockReset().mockResolvedValue({ id: 'draft', data: {} })
    manual.parseEntryForm.mockReset().mockReturnValue(structuredClone(form))
    manual.priceEntry.mockReset().mockImplementation((input: { shipping_excl_cents: number }) => Promise.resolve(priced(input)))
    calculateClassShipping.mockReset()
  })
  afterEach(() => {
    vi.useRealTimers()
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
})
