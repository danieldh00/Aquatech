import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { stubFetch, type Routes } from '@/__tests__/fake-api'

import OvernameView from '../OvernameView.vue'

const steps = [
  { key: 'mail', label: 'E-mailinstellingen', state: 'done', at: '2026-12-12T10:00:00+00:00', counts: {} },
  { key: 'klanten', label: 'Klanten en debiteuren', state: 'done', at: '2026-12-12T10:01:00+00:00', counts: { customers: 120, logins_linked: 0 } },
  { key: 'artikelen', label: 'Leveranciers en artikelen', state: 'failed', at: '2026-12-12T10:02:00+00:00', counts: {} },
  { key: 'voorraad', label: 'Voorraad', state: 'waiting', at: null, counts: {} },
]

async function mountWith(routes: Routes) {
  stubFetch(routes)
  const wrapper = mount(OvernameView, { attachTo: document.body })
  await flushPromises()
  return wrapper
}

describe('OvernameView', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    document.body.innerHTML = ''
  })

  it('lists every step with its status and the counts above zero', async () => {
    const wrapper = await mountWith({ 'GET /api/admin/overname': [200, { steps }] })
    const rows = wrapper.findAll('tbody tr')
    expect(rows).toHaveLength(4)
    expect(rows[0]?.text()).toContain('E-mailinstellingen')
    expect(rows[1]?.text()).toContain('Klaar')
    expect(rows[1]?.text()).toContain('customers 120')
    expect(rows[1]?.text()).not.toContain('logins_linked')
    expect(rows[2]?.text()).toContain('Mislukt')
    expect(rows[3]?.text()).toContain('Wacht')
  })

  it('says why it could not load', async () => {
    const wrapper = await mountWith({ 'GET /api/admin/overname': [403, { message: 'Geen toegang.' }] })
    expect(wrapper.text()).toContain('De voortgang kon niet worden geladen')
  })
})
