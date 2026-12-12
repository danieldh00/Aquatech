import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { stubFetch, type Routes } from '@/__tests__/fake-api'
import { documentLayout } from '@/__tests__/settings-fixtures'

import DocumentopmaakView from '../DocumentopmaakView.vue'

const overview = { data: documentLayout, defaults: documentLayout }

async function mountWith(routes: Routes) {
  stubFetch(routes)
  const fetchSpy = vi.spyOn(globalThis, 'fetch')
  const wrapper = mount(DocumentopmaakView, { attachTo: document.body })
  await flushPromises()
  return { wrapper, fetchSpy }
}

describe('DocumentopmaakView', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    vi.restoreAllMocks()
    document.body.innerHTML = ''
  })

  it('shows the layout and only asks for a file with an own logo', async () => {
    const { wrapper } = await mountWith({ 'GET /api/admin/document-layout': [200, overview] })
    expect(wrapper.text()).toContain('Kop en kleuren')
    expect(wrapper.find('input[type="file"]').exists()).toBe(false)
    await wrapper.findAll('select')[0]?.setValue('custom')
    expect(wrapper.find('input[type="file"]').exists()).toBe(true)
  })

  it('saves the whole layout and shows a field error', async () => {
    const { wrapper, fetchSpy } = await mountWith({
      'GET /api/admin/document-layout': [200, overview],
      'PUT /api/admin/document-layout': [422, { message: 'Ongeldig', errors: { headerColor: ['Te licht voor witte tekst.'] } }],
    })
    await wrapper.get('input[name="pageNumbers"]').setValue(false)
    await wrapper.get('#document-layout-form').trigger('submit')
    await flushPromises()
    const call = (fetchSpy.mock.calls as [string, RequestInit | undefined][]).find(([, init]) => init?.method === 'PUT')
    expect(JSON.parse(call?.[1]?.body as string)).toEqual({ ...documentLayout, pageNumbers: false })
    expect(wrapper.text()).toContain('Te licht voor witte tekst.')
  })

  it('saves and confirms', async () => {
    const { wrapper } = await mountWith({
      'GET /api/admin/document-layout': [200, overview],
      'PUT /api/admin/document-layout': [200, overview],
    })
    await wrapper.get('#document-layout-form').trigger('submit')
    await flushPromises()
    expect(wrapper.text()).toContain('De documentopmaak is opgeslagen.')
  })
})
