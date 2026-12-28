import { flushPromises, mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import recorded from '@/api/__tests__/contracts/customer-card-admin.json'
import { customerCardSchema } from '@/api/klanten'

import CustomerDocumentsCard from '../CustomerDocumentsCard.vue'

describe('CustomerDocumentsCard', () => {
  it('shows a draft invoice, which has no number yet, as Concept', () => {
    const invoices = customerCardSchema.parse(recorded).invoices ?? []
    expect(invoices.some((invoice) => invoice.number === null)).toBe(true)
    const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/facturen/:id', name: 'invoice', component: { template: '<div />' } }] })
    const wrapper = mount(CustomerDocumentsCard, { props: { invoices }, global: { plugins: [router] } })
    expect(wrapper.get('tbody tr td').text()).toBe('Concept')
  })

  it('lists the orders with a link to each, and only when they are passed in (Melding: TAK-0545, V-065)', async () => {
    const orders = customerCardSchema.parse(recorded).orders ?? []
    expect(orders.length).toBeGreaterThan(0)
    const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/bestellingen/:id', name: 'order', component: { template: '<div />' } }] })
    const wrapper = mount(CustomerDocumentsCard, { props: { orders }, global: { plugins: [router] } })
    expect(wrapper.findAll('h2').map((title) => title.text())).toEqual(['Bestellingen'])
    expect(wrapper.get('tbody tr').text()).toContain(orders[0]?.number)
    await wrapper.get('tbody tr').trigger('click')
    await flushPromises()
    expect(router.currentRoute.value.path).toBe(`/bestellingen/${orders[0]?.id ?? ''}`)
    expect(mount(CustomerDocumentsCard, { global: { plugins: [router] } }).text()).toBe('')
  })
})
