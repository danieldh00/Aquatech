import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { stubFetch } from '@/__tests__/fake-api'

import ScheepsvolgingView from '../ScheepsvolgingView.vue'

const off = { ais: { enabled: false, api_key_set: false, ready: false } }

describe('Scheepsvolging', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
  })

  it('shows the state, saves the key and never shows it back', async () => {
    const calls = stubFetch({
      'GET /api/admin/ais-stream': [200, off],
      'PUT /api/admin/ais-stream': [200, { ais: { enabled: true, api_key_set: true, ready: true } }],
    })
    const wrapper = mount(ScheepsvolgingView)
    await flushPromises()
    expect(wrapper.text()).toContain('Uit: de verwachte aankomst')
    await wrapper.find('input[type="checkbox"]').setValue(true)
    await wrapper.find('input[type="password"]').setValue('geheim')
    await wrapper.find('form').trigger('submit')
    await flushPromises()
    expect(calls).toContain('PUT /api/admin/ais-stream')
    expect(wrapper.text()).toContain('De koppeling is opgeslagen.')
    expect(wrapper.text()).toContain('Actief')
    expect((wrapper.find('input[type="password"]').element as HTMLInputElement).value).toBe('')
  })

  it('shows a refused key from the test', async () => {
    stubFetch({
      'GET /api/admin/ais-stream': [200, { ais: { enabled: true, api_key_set: true, ready: true } }],
      'POST /api/admin/ais-stream/test': [200, { ok: false, message: 'aisstream.io weigerde de sleutel.' }],
    })
    const wrapper = mount(ScheepsvolgingView)
    await flushPromises()
    await wrapper.findAll('button').find((button) => button.text() === 'Verbinding testen')?.trigger('click')
    await flushPromises()
    expect(wrapper.text()).toContain('weigerde de sleutel')
  })
})
