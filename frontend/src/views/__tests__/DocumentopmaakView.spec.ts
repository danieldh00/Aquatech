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
    const { wrapper } = await mountWith({ 'GET /api/admin/document-layout?kind=handel': [200, overview] })
    expect(wrapper.text()).toContain('Kop en kleuren')
    expect(wrapper.find('input[type="file"]').exists()).toBe(false)
    await wrapper.findAll('select')[0]?.setValue('custom')
    expect(wrapper.find('input[type="file"]').exists()).toBe(true)
  })

  it('downloads a sample PDF of the layout in the form, also when it is not saved', async () => {
    const urlApi = URL as unknown as { createObjectURL: (blob: Blob) => string; revokeObjectURL: (url: string) => void }
    urlApi.createObjectURL = () => 'blob:voorbeeld'
    const clicked: string[] = []
    vi.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(function (this: HTMLAnchorElement) {
      clicked.push(this.download)
    })
    urlApi.revokeObjectURL = () => undefined
    const { wrapper, fetchSpy } = await mountWith({
      'GET /api/admin/document-layout?kind=handel': [200, overview],
      'POST /api/admin/document-layout/preview': [200, {}],
    })
    await wrapper.get('input[name="pageNumbers"]').setValue(false)
    await wrapper.findAll('button').find((candidate) => candidate.text() === 'Voorbeeld-PDF')?.trigger('click')
    await flushPromises()
    expect(clicked).toEqual(['voorbeeld-documentopmaak-handel.pdf'])
    expect(wrapper.find('iframe').exists()).toBe(false)
    const call = (fetchSpy.mock.calls as [string, RequestInit | undefined][]).find(([, init]) => init?.method === 'POST')
    expect(JSON.parse(call?.[1]?.body as string)).toMatchObject({ pageNumbers: false })
  })

  it('saves the whole layout and shows a field error', async () => {
    const { wrapper, fetchSpy } = await mountWith({
      'GET /api/admin/document-layout?kind=handel': [200, overview],
      'PUT /api/admin/document-layout?kind=handel': [422, { message: 'Ongeldig', errors: { headerColor: ['Te licht voor witte tekst.'] } }],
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
      'GET /api/admin/document-layout?kind=handel': [200, overview],
      'PUT /api/admin/document-layout?kind=handel': [200, overview],
    })
    await wrapper.get('#document-layout-form').trigger('submit')
    await flushPromises()
    expect(wrapper.text()).toContain('De documentopmaak van Handel is opgeslagen.')
  })

  it('keeps the layout of Installatie apart from that of Handel', async () => {
    const installation = { ...documentLayout, companyName: 'Voorbeeld Installatie' }
    const { wrapper, fetchSpy } = await mountWith({
      'GET /api/admin/document-layout?kind=handel': [200, overview],
      'GET /api/admin/document-layout?kind=installatie': [200, { data: installation, defaults: installation }],
      'PUT /api/admin/document-layout?kind=installatie': [200, { data: installation, defaults: installation }],
    })
    const name = () => wrapper.findAll('input').find((input) => (input.element as HTMLInputElement).value.startsWith('Voorbeeld'))
    const choose = async (label: string) => {
      await wrapper.findAll('.choice').find((button) => button.text().startsWith(label))?.trigger('click')
      await flushPromises()
    }
    await name()?.setValue('Voorbeeld Handel BV')
    await choose('Installatie')
    expect((name()?.element as HTMLInputElement).value).toBe('Voorbeeld Installatie')
    expect(wrapper.findAll('.choice')[0]?.text()).toContain('niet opgeslagen')
    await wrapper.get('#document-layout-form').trigger('submit')
    await flushPromises()
    const call = (fetchSpy.mock.calls as [string, RequestInit | undefined][]).find(([, init]) => init?.method === 'PUT')
    expect(call?.[0]).toContain('kind=installatie')
    await choose('Handel')
    expect((name()?.element as HTMLInputElement).value).toBe('Voorbeeld Handel BV')
  })

  it('shows Handel again, with what was typed, after Installatie failed to load', async () => {
    const { wrapper } = await mountWith({
      'GET /api/admin/document-layout?kind=handel': [200, { ...overview, data: { ...documentLayout, companyName: 'Voorbeeld' } }],
      'GET /api/admin/document-layout?kind=installatie': [500, { message: 'Storing' }],
    })
    const name = () => wrapper.findAll('input').find((input) => (input.element as HTMLInputElement).value.startsWith('Voorbeeld'))
    await name()?.setValue('Voorbeeld BV')
    for (const label of ['Installatie', 'Handel']) {
      await wrapper.findAll('.choice').find((button) => button.text().startsWith(label))?.trigger('click')
      await flushPromises()
      expect(wrapper.text().includes('kon niet worden geladen')).toBe(label === 'Installatie')
    }
    expect((name()?.element as HTMLInputElement).value).toBe('Voorbeeld BV')
  })
})
