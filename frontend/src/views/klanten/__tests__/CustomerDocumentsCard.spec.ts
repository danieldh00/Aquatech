import { mount } from '@vue/test-utils'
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
})
