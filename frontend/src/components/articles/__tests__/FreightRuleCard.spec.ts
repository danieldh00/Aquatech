import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { stubFetch } from '@/__tests__/fake-api'

import FreightRuleCard from '../FreightRuleCard.vue'

const categoryId = '0193a1c2-7d4e-7f00-8a00-0000000e0002'
const units = [{ key: 'europallet', label: 'Europallet', ldm: '0.4' }]
const view = (rule: Record<string, unknown>, resolved: Record<string, unknown>) => ({
  rule: { mode: '', pct: null, per_quantity: null, unit: '', ...rule },
  resolved: { mode: 'percentage', pct: '3', per_quantity: null, unit: '', source: 'standaard', warning: null, ...resolved },
  settings: { default_pct: '3', units },
})

describe('FreightRuleCard', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    document.body.innerHTML = ''
  })

  it('shows the rule that applies and saves an own rule per unit', async () => {
    const calls = stubFetch({
      [`GET /api/stock/categories/${categoryId}/freight`]: [200, view({}, {})],
      [`PUT /api/stock/categories/${categoryId}/freight`]: [200, view({ mode: 'per_eenheid', per_quantity: '120', unit: 'europallet' }, { mode: 'per_eenheid', pct: null, per_quantity: '120', unit: 'europallet', source: 'categorie' })],
    })
    const wrapper = mount(FreightRuleCard, { props: { subject: 'categories', subjectId: categoryId }, attachTo: document.body })
    await flushPromises()
    expect(wrapper.text()).toContain('Nu geldt: 3% (standaardpercentage)')
    await wrapper.get('select').setValue('per_eenheid')
    const inputs = wrapper.findAll('input')
    await inputs[0]?.setValue('120')
    await wrapper.findAll('select')[1]?.setValue('europallet')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(calls).toContain(`PUT /api/stock/categories/${categoryId}/freight`)
    expect(wrapper.text()).toContain('120 per Europallet (categorie)')
    expect(wrapper.text()).toContain('De vrachtregel is opgeslagen.')
  })

  it('shows a load error', async () => {
    stubFetch({})
    const wrapper = mount(FreightRuleCard, { props: { subject: 'articles', subjectId: categoryId }, attachTo: document.body })
    await flushPromises()
    expect(wrapper.text()).toContain('De vrachtregel kon niet worden geladen')
  })
})
