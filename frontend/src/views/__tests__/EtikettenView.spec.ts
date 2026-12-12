import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

import { fakeApi, owner, stubFetch, type Routes } from '@/__tests__/fake-api'
import { refreshSession, resetSessionForTests } from '@/session'

import EtikettenView from '../EtikettenView.vue'

const small = { key: 'zebra-57x32', name: 'Zebra 57 × 32 mm', width_mm: 57, height_mm: 32, barcode: 'auto', show_name: true, show_code: true, show_price: true, price: 'incl' }
const large = { key: 'zebra-102x51', name: 'Zebra 102 × 51 mm', width_mm: 102, height_mm: 51, barcode: 'ean', show_name: true, show_code: false, show_price: false, price: 'excl' }
const config = { templates: [small, large], default_key: 'zebra-57x32' }

async function mountWith(routes: Routes = {}) {
  const calls = stubFetch({ 'GET /api/articles/label-templates': [200, config], ...routes })
  const bodies: unknown[] = []
  const stubbed = globalThis.fetch
  vi.stubGlobal('fetch', (input: RequestInfo | URL, init?: RequestInit) => {
    if (init?.method === 'PUT' && typeof init.body === 'string') bodies.push(JSON.parse(init.body))
    return stubbed(input, init)
  })
  const wrapper = mount(EtikettenView, { attachTo: document.body })
  await flushPromises()
  return { wrapper, calls, bodies }
}

describe('EtikettenView', () => {
  beforeEach(async () => {
    resetSessionForTests()
    await refreshSession(fakeApi({ 'GET /api/me': [200, owner] }))
  })

  afterEach(() => {
    vi.unstubAllGlobals()
    document.body.innerHTML = ''
  })

  it('shows the templates with size, kind of barcode and the default', async () => {
    const { wrapper } = await mountWith()
    expect(wrapper.findAll('section')).toHaveLength(2)
    const inputs = wrapper.findAll('input[inputmode="decimal"]').map((input) => (input.element as HTMLInputElement).value)
    expect(inputs).toEqual(['57', '32', '102', '51'])
    expect(wrapper.findAll('select')[0]?.element).toHaveProperty('value', 'auto')
    expect(wrapper.findAll('select')[2]?.element).toHaveProperty('value', 'ean')
    expect(wrapper.findAll('input[type="radio"]').map((radio) => (radio.element as HTMLInputElement).checked)).toEqual([true, false])
  })

  it('saves the changes with the key of an existing template and none for a new one', async () => {
    const { wrapper, bodies } = await mountWith({ 'PUT /api/articles/label-templates': [200, config] })
    await wrapper.findAll('input[inputmode="decimal"]')[0]?.setValue('60,5')
    await wrapper.findAll('button').find((button) => button.text() === 'Sjabloon toevoegen')?.trigger('click')
    await wrapper.findAll('input[type="radio"]')[1]?.setValue(true)
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(bodies).toHaveLength(1)
    const sent = bodies[0] as { templates: { key: string | null; width_mm: number; name: string }[]; default_key: string }
    expect(sent.templates.map((template) => template.key)).toEqual(['zebra-57x32', 'zebra-102x51', null])
    expect(sent.templates[0]?.width_mm).toBe(60.5)
    expect(sent.default_key).toBe('zebra-102x51')
    expect(wrapper.text()).toContain('De sjablonen zijn opgeslagen.')
  })

  it('removes a template but keeps at least one', async () => {
    const { wrapper } = await mountWith()
    await wrapper.findAll('button').find((button) => button.text() === 'Verwijderen')?.trigger('click')
    expect(wrapper.findAll('section')).toHaveLength(1)
    expect(wrapper.findAll('button').some((button) => button.text() === 'Verwijderen')).toBe(false)
  })

  it('shows a refused size at its field and a list error in general', async () => {
    const { wrapper } = await mountWith({
      'PUT /api/articles/label-templates': [422, { message: 'x', errors: { 'templates.0.width_mm': ['Een etiket is minstens 15 mm breed.'], templates: ['Een naam komt twee keer voor.'] } }],
    })
    await wrapper.findAll('input[inputmode="decimal"]')[0]?.setValue('10')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(wrapper.text()).toContain('Een etiket is minstens 15 mm breed.')
    expect(wrapper.text()).toContain('Een naam komt twee keer voor.')
  })

  it('is read-only without the right beheer', async () => {
    resetSessionForTests()
    await refreshSession(fakeApi({ 'GET /api/me': [200, { ...owner, rights: ['voorraad'] }] }))
    const { wrapper } = await mountWith()
    expect(wrapper.text()).toContain('Alleen een beheerder kan de sjablonen wijzigen.')
    expect(wrapper.get('button[type="submit"]').attributes('disabled')).toBeDefined()
    expect(wrapper.findAll('input[type="text"]')[0]?.attributes('disabled')).toBeDefined()
  })
})
