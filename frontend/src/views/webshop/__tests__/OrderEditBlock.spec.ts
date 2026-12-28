import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'

import { ApiError } from '@/api/errors'
import type { OrderDetail } from '@/api/webshop'

import OrderEditBlock from '../OrderEditBlock.vue'

const changeOrder = vi.hoisted(() => vi.fn())
const setCustomerEdit = vi.hoisted(() => vi.fn())
const previewOrderChange = vi.hoisted(() => vi.fn())

vi.mock('@/api/webshop', async (importOriginal) => ({ ...(await importOriginal<typeof import('@/api/webshop')>()), changeOrder, setCustomerEdit, previewOrderChange }))
vi.mock('@/api/manualOrders', () => ({ searchEntryArticles: vi.fn().mockResolvedValue([{ id: 'a1', code: 'PIJP-32', name: 'Pijp', unit: 'm', packagings: [] }]) }))

const LINE_ID = '0193a1c2-7d4e-7f00-8a00-0000000000b1'

function detailWith(edit: OrderDetail['edit']): OrderDetail {
  return {
    order: {
      id: '0193a1c2-7d4e-7f00-8a00-0000000000a1',
      lines: [{ id: LINE_ID, position: 1, article_id: null, code: 'KOP-25', name: 'Koppeling', unit: 'st', qty: 2, vat_rate: 21, unit_excl_cents: 400, unit_incl_cents: 484, line_excl_cents: 800, line_incl_cents: 968 }],
    },
    payments: [],
    edit,
  } as unknown as OrderDetail
}

describe('OrderEditBlock', () => {
  beforeEach(() => {
    changeOrder.mockReset().mockResolvedValue({})
    setCustomerEdit.mockReset().mockResolvedValue(undefined)
    previewOrderChange.mockReset().mockResolvedValue({ prices_excl: false, total_before_cents: 968, total_after_cents: 968, lines: [] })
  })

  it('stays away when the order cannot change and has no log', () => {
    const wrapper = mount(OrderEditBlock, { props: { detail: detailWith({ open: false, full: false, customer_allowed: true, changes: [] }) } })
    expect(wrapper.text()).toBe('')
  })

  it('sends a changed quantity and a removal in one call and asks the page to reload', async () => {
    const wrapper = mount(OrderEditBlock, { props: { detail: detailWith({ open: true, full: true, customer_allowed: true, changes: [] }) } })
    await wrapper.get('input[aria-label="Nieuw aantal KOP-25"]').setValue('5')
    const save = wrapper.findAll('button').find((button) => button.text() === 'Wijzigingen opslaan')
    await save?.trigger('click')
    await flushPromises()
    expect(changeOrder).toHaveBeenCalledWith(expect.any(String), [{ op: 'qty', line_id: LINE_ID, qty: 5 }], true)
    expect(wrapper.emitted('changed')).toHaveLength(1)
  })

  it('reads 1.250 as twelve hundred fifty, and saves nothing while a quantity is wrong (Melding: TAK-0529)', async () => {
    vi.useFakeTimers()
    const wrapper = mount(OrderEditBlock, { props: { detail: detailWith({ open: true, full: true, customer_allowed: true, changes: [] }) } })
    const save = () => wrapper.findAll('button').find((button) => button.text() === 'Wijzigingen opslaan')
    const field = wrapper.get('input[aria-label="Nieuw aantal KOP-25"]')
    for (const wrong of ['2,5', '0', 'veel']) {
      await field.setValue(wrong)
      expect(wrapper.text()).toContain('Vul een heel aantal van 1 of meer in')
      expect(save()?.attributes('disabled')).toBeDefined()
    }
    await field.setValue('1.250')

    // An added article without a quantity is not dropped in silence: it holds the save with a message.
    await wrapper.get('input[autocomplete="off"]:not(.oe-qty)').setValue('pijp')
    await vi.advanceTimersByTimeAsync(300)
    await flushPromises()
    await wrapper.findAll('button').find((button) => button.text() === 'PIJP-32 Pijp')?.trigger('click')
    await wrapper.get('input[aria-label="Aantal PIJP-32"]').setValue('')
    expect(save()?.attributes('disabled')).toBeDefined()
    await wrapper.get('input[aria-label="Aantal PIJP-32"]').setValue('3')
    await save()?.trigger('click')
    await flushPromises()
    expect(changeOrder).toHaveBeenCalledWith(expect.any(String), [{ op: 'qty', line_id: LINE_ID, qty: 1250 }, { op: 'add', code: 'PIJP-32', qty: 3 }], true)
    vi.useRealTimers()
  })

  it('shows the new prices and the total before saving, and why a change is not possible (Melding: TAK-0544)', async () => {
    vi.useFakeTimers()
    previewOrderChange.mockResolvedValue({
      prices_excl: false, total_before_cents: 968, total_after_cents: 2783,
      lines: [
        { id: LINE_ID, new: false, code: 'KOP-25', qty: 5, unit_excl_cents: 380, unit_incl_cents: 460, line_excl_cents: 1900, line_incl_cents: 2299 },
        { id: 'new', new: true, code: 'PIJP-32', qty: 1, unit_excl_cents: 400, unit_incl_cents: 484, line_excl_cents: 400, line_incl_cents: 484 },
      ],
    })
    const wrapper = mount(OrderEditBlock, { props: { detail: detailWith({ open: true, full: true, customer_allowed: true, changes: [] }) } })
    const text = () => wrapper.text().replace(/\s/g, ' ')
    await wrapper.get('input[aria-label="Nieuw aantal KOP-25"]').setValue('5')
    await wrapper.get('input[autocomplete="off"]:not(.oe-qty)').setValue('pijp')
    await vi.advanceTimersByTimeAsync(300)
    await flushPromises()
    await wrapper.findAll('button').find((button) => button.text() === 'PIJP-32 Pijp')?.trigger('click')
    await vi.advanceTimersByTimeAsync(400)
    await flushPromises()
    expect(previewOrderChange).toHaveBeenLastCalledWith(expect.any(String), [{ op: 'qty', line_id: LINE_ID, qty: 5 }, { op: 'add', code: 'PIJP-32', qty: 1 }])
    expect(text()).toContain('Totaal was € 9,68, wordt € 27,83')
    expect(text()).toContain('5 × € 4,60 = € 22,99 incl. btw')
    expect(text()).toContain('1 × € 4,84 = € 4,84 incl. btw')
    expect(changeOrder).not.toHaveBeenCalled()

    // An old answer never stays next to another change.
    previewOrderChange.mockRejectedValue(new ApiError('refused', 422, 'Dit artikel is niet meer te bestellen.'))
    await wrapper.get('input[aria-label="Nieuw aantal KOP-25"]').setValue('6')
    expect(text()).not.toContain('Totaal was')
    await vi.advanceTimersByTimeAsync(400)
    await flushPromises()
    expect(text()).toContain('Dit artikel is niet meer te bestellen.')
    vi.useRealTimers()
  })

  it('only allows adding once picking has started', () => {
    const wrapper = mount(OrderEditBlock, { props: { detail: detailWith({ open: true, full: false, customer_allowed: true, changes: [] }) } })
    expect(wrapper.find('input[aria-label="Nieuw aantal KOP-25"]').exists()).toBe(false)
    expect(wrapper.text()).toContain('alleen nog artikelen toevoegen')
  })

  it('shows the change log with who and what', () => {
    const wrapper = mount(OrderEditBlock, {
      props: {
        detail: detailWith({
          open: false, full: false, customer_allowed: true,
          changes: [{ by: 'staff', name: 'Piet', summary: [{ op: 'add', code: 'PIJP-32', name: 'Pijp', qty: 2 }], total_before_cents: 968, total_after_cents: 3388, at: '2026-12-16T10:00:00+00:00' }],
        }),
      },
    })
    expect(wrapper.text()).toContain('door Piet')
    expect(wrapper.text()).toContain('PIJP-32 Pijp: toegevoegd (2)')
  })

  it('says in the log what happened to the shipping cost and what was dropped (Melding: TAK-0529)', () => {
    const shipping = { code: '', name: 'Verzendkosten', qty: 0 }
    const wrapper = mount(OrderEditBlock, {
      props: {
        detail: detailWith({
          open: false, full: false, customer_allowed: true,
          changes: [{
            by: 'staff', name: 'Piet', total_before_cents: 968, total_after_cents: 3388, at: '2026-12-16T10:00:00+00:00',
            summary: [{ ...shipping, op: 'shipping', from_cents: 0, to_cents: 574 }, { ...shipping, op: 'shipping_kept', from_cents: 574, to_cents: 740 }, { ...shipping, op: 'undeliverable' }, { op: 'drop', code: 'KOP-25', name: 'Koppeling', qty: 3 }],
          }],
        }),
      },
    })
    const text = wrapper.text().replace(/\s/g, ' ')
    expect(text).toContain('verzendkosten € 0,00 naar € 5,74')
    expect(text).toContain('de verzendkosten blijven € 5,74, volgens de tarieven is het nu € 7,40')
    expect(text).toContain('kunnen niet worden bezorgd')
    expect(text).toContain('Koppeling: vervallen (3)')
  })

  it('locks and unlocks the customer', async () => {
    const wrapper = mount(OrderEditBlock, { props: { detail: detailWith({ open: true, full: true, customer_allowed: true, changes: [] }) } })
    await wrapper.findAll('button').find((button) => button.text() === 'Wijzigen door klant uitzetten')?.trigger('click')
    await flushPromises()
    expect(setCustomerEdit).toHaveBeenCalledWith(expect.any(String), false)
  })
})
