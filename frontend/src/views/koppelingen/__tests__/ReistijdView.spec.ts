import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { stubFetch } from '@/__tests__/fake-api'

import ReistijdView from '../ReistijdView.vue'

const off = { route: { enabled: false, api_key_set: false, ready: false } }

describe('Reistijd', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
  })

  it('shows the state, saves the key and never shows it back', async () => {
    const calls = stubFetch({
      'GET /api/admin/route-service': [200, off],
      'PUT /api/admin/route-service': [200, { route: { enabled: true, api_key_set: true, ready: true } }],
    })
    const wrapper = mount(ReistijdView)
    await flushPromises()
    expect(wrapper.text()).toContain('Uit: afstand en reistijd')
    await wrapper.find('input[type="checkbox"]').setValue(true)
    await wrapper.find('input[type="password"]').setValue('geheim')
    await wrapper.find('form').trigger('submit')
    await flushPromises()
    expect(calls).toContain('PUT /api/admin/route-service')
    expect(wrapper.text()).toContain('De koppeling is opgeslagen.')
    expect(wrapper.text()).toContain('Actief')
    expect((wrapper.find('input[type="password"]').element as HTMLInputElement).value).toBe('')
  })

  it('shows a refused key from the test', async () => {
    stubFetch({
      'GET /api/admin/route-service': [200, { route: { enabled: true, api_key_set: true, ready: true } }],
      'POST /api/admin/route-service/test': [200, { ok: false, message: 'openrouteservice weigerde de sleutel.' }],
    })
    const wrapper = mount(ReistijdView)
    await flushPromises()
    await wrapper.findAll('button').find((button) => button.text() === 'Verbinding testen')?.trigger('click')
    await flushPromises()
    expect(wrapper.text()).toContain('weigerde de sleutel')
  })
})
