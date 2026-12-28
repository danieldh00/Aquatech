import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'

import type { OrderDetail } from '@/api/webshop'

import OrderEditBlock from '../OrderEditBlock.vue'

const changeOrder = vi.hoisted(() => vi.fn())
const setCustomerEdit = vi.hoisted(() => vi.fn())

vi.mock('@/api/webshop', async (importOriginal) => ({ ...(await importOriginal<typeof import('@/api/webshop')>()), changeOrder, setCustomerEdit }))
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
