import { flushPromises, mount, RouterLinkStub } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { stubFetch } from '@/__tests__/fake-api'

import GoogleMetenView from '../GoogleMetenView.vue'

const empty = { analytics_id: '', clarity_id: '', ads_id: '', ads_label: '', tag_manager_id: '', analytics_on: false, clarity_on: false, ads_on: false, tag_manager_on: false }
const render = () => mount(GoogleMetenView, { attachTo: document.body, global: { stubs: { RouterLink: RouterLinkStub } } })

describe('Google en meten', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    vi.restoreAllMocks()
  })

  it('saves the IDs without spaces and tells what is on', async () => {
    stubFetch({
      'GET /api/webshop/measurement': [200, { measurement: { ...empty, ads_on: true } }],
      'PUT /api/webshop/measurement': [200, { measurement: { ...empty, ads_id: 'AW-123456789', ads_label: 'AbC-dEf', ads_on: true } }],
    })
    const fetchSpy = vi.spyOn(globalThis, 'fetch')
    const wrapper = render()
    await flushPromises()
    expect(wrapper.text()).toContain('Staat aan, maar doet niets zonder ID.')
    await wrapper.get('input[name="ads_id"]').setValue(' AW-123456789 ')
    await wrapper.get('input[name="ads_label"]').setValue('AbC-dEf')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    const body = fetchSpy.mock.calls.find(([, init]) => init?.method === 'PUT')?.[1]?.body
    expect(JSON.parse(body as string)).toEqual({ analytics_id: '', clarity_id: '', ads_id: 'AW-123456789', ads_label: 'AbC-dEf', tag_manager_id: '' })
    expect(wrapper.text()).toContain('De ID’s zijn opgeslagen.')
    expect(wrapper.text()).not.toContain('zonder ID.')
  })

  it('shows a refused ID at its field', async () => {
    stubFetch({
      'GET /api/webshop/measurement': [200, { measurement: empty }],
      'PUT /api/webshop/measurement': [422, { message: 'Controleer de velden.', errors: { tag_manager_id: ['Een Tag Manager-ID begint met GTM-.'] } }],
    })
    const wrapper = render()
    await flushPromises()
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(wrapper.text()).toContain('Een Tag Manager-ID begint met GTM-.')
    expect(wrapper.get('input[name="tag_manager_id"]').attributes('aria-invalid')).toBe('true')
  })

  it('explains that the container takes over Google Ads', async () => {
    stubFetch({ 'GET /api/webshop/measurement': [200, { measurement: { ...empty, ads_id: 'AW-123456789', ads_label: 'AbC-dEf', tag_manager_id: 'GTM-ABC1234', ads_on: true, tag_manager_on: true } }] })
    const wrapper = render()
    await flushPromises()
    expect(wrapper.text()).toContain('gebruikt deze twee velden nu niet')
  })
})
