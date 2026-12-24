import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { stubFetch, type Routes } from '@/__tests__/fake-api'

import ArtikelenOmzettenView from '../ArtikelenOmzettenView.vue'

const readyId = '0193a1c2-7d4e-7f00-8a00-0000000000a1'
const looseId = '0193a1c2-7d4e-7f00-8a00-0000000000a2'
const groupId = '0193a1c2-7d4e-7f00-8a00-0000000000a3'
const kindId = '0193a1c2-7d4e-7f00-8a00-0000000000c1'

const base = { is_sub_item: false, thread: '', note: '' }
const proposals = {
  open: 3,
  next_after: null,
  converted: 1,
  kinds: [{ id: kindId, label: 'UD.KBI – Koppeling binnendraad' }],
  items: [
    { ...base, id: readyId, code: 'OUD-1', name: 'Koppeling 20 mm', is_group: false, sub_group_id: kindId, diameter: '20', thread: '34', new_code: 'UD.KBI.20.34', status: 'klaar' },
    { ...base, id: looseId, code: 'OUD-2', name: 'Onbekend', is_group: false, sub_group_id: '', diameter: '', new_code: '', status: 'geen_soort', note: 'Geen soort herkend in de naam; kies er een.' },
    { ...base, id: groupId, code: 'GRP-1', name: 'Koppeling groep', is_group: true, sub_group_id: kindId, diameter: '', new_code: 'UD.KBI', status: 'klaar' },
  ],
}

async function mountWith(routes: Routes) {
  const calls = stubFetch(routes)
  const wrapper = mount(ArtikelenOmzettenView)
  await flushPromises()
  return { wrapper, calls }
}

const savedFiles = vi.hoisted(() => ({ names: [] as string[] }))
vi.mock('@/utils/save-file', () => ({ saveFile: (_blob: Blob, name: string) => savedFiles.names.push(name) }))
vi.mock('@/planner/excel', () => ({
  XLSX_TYPE: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
  loadExcel: () => Promise.resolve({
    Workbook: class {
      readonly xlsx = { writeBuffer: () => Promise.resolve(new ArrayBuffer(1)) }
      addWorksheet() {
        return { columns: [], views: [], getRow: () => ({ font: {} }), addRow: () => undefined }
      }
    },
  }),
}))

describe('ArtikelenOmzettenView', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
  })

  it('shows a message without articles to convert', async () => {
    const { wrapper } = await mountWith({ 'GET /api/articles/code-conversion': [200, { items: [], converted: 0, open: 0, next_after: null, kinds: [] }] })
    expect(wrapper.text()).toContain('Geen artikelen om om te zetten.')
  })

  it('shows a load error', async () => {
    const { wrapper } = await mountWith({ 'GET /api/articles/code-conversion': [500, { message: 'stuk' }] })
    expect(wrapper.text()).toContain('De voorstellen konden niet worden geladen')
  })

  it('walks through the series with the cursor', async () => {
    const { wrapper, calls } = await mountWith({
      'GET /api/articles/code-conversion': [200, { ...proposals, next_after: 'OUD-9' }],
      'GET /api/articles/code-conversion?after=OUD-9': [200, { ...proposals, next_after: null }],
    })
    const next = wrapper.findAll('button').find((candidate) => candidate.text() === 'Volgende reeks')
    expect(next).toBeDefined()
    expect(wrapper.text()).not.toContain('Naar de eerste reeks')
    await next?.trigger('click')
    await flushPromises()
    expect(calls).toContain('GET /api/articles/code-conversion?after=OUD-9')
    expect(wrapper.text()).not.toContain('Volgende reeks')
    const first = wrapper.findAll('button').find((candidate) => candidate.text() === 'Naar de eerste reeks')
    await first?.trigger('click')
    await flushPromises()
    expect(calls.filter((call) => call === 'GET /api/articles/code-conversion')).toHaveLength(2)
  })

  it('ticks ready lines, converts them and shows the outcome per line', async () => {
    const { wrapper, calls } = await mountWith({
      'GET /api/articles/code-conversion': [200, proposals],
      'POST /api/articles/code-conversion': [
        200,
        { converted: 1, results: [{ id: readyId, ok: true, code: 'UD.KBI.20.34', old_code: 'OUD-1', warning: 'Oud nummer niet bewaard.' }, { id: groupId, ok: false, error: 'Code bezet.', status: 'bezet' }] },
      ],
    })
    expect(wrapper.text()).toContain('3 artikelen zonder soort, 1 al omgezet')
    const button = wrapper.findAll('button').find((candidate) => candidate.text().includes('omzetten'))
    expect(button?.text()).toBe('2 omzetten')
    await button?.trigger('click')
    await flushPromises()
    expect(calls).toContain('POST /api/articles/code-conversion')
    expect(wrapper.text()).toContain('1 van 2 artikelen omgezet.')
    expect(wrapper.text()).toContain('Oud nummer niet bewaard.')
    expect(wrapper.text()).toContain('Code bezet.')
  })

  it('lets the user tick everything and fix a line, and shows a refused request', async () => {
    const { wrapper } = await mountWith({
      'GET /api/articles/code-conversion': [200, { ...proposals, open: 5, next_after: 'GRP-1' }],
      'POST /api/articles/code-conversion': [422, { message: 'x', errors: { rows: ['Er zijn geen regels.'] } }],
    })
    expect(wrapper.text()).toContain('Een reeks van 3 artikelen')
    await wrapper.get('input[aria-label="Alles kiezen"]').setValue(true)
    await wrapper.get('input[aria-label="Alles kiezen"]').setValue(false)
    expect(wrapper.findAll('button').find((candidate) => candidate.text().includes('omzetten'))?.attributes('disabled')).toBeDefined()
    await wrapper.get('input[aria-label="Alles kiezen"]').setValue(true)
    await wrapper.get('select[aria-label="Soort van OUD-2"]').setValue(kindId)
    await wrapper.get('input[aria-label="Diameter van OUD-2"]').setValue('25')
    await wrapper.findAll('button').find((candidate) => candidate.text().includes('omzetten'))?.trigger('click')
    await flushPromises()
    expect(wrapper.text()).toContain('Er zijn geen regels.')
  })

  it('downloads the lines as Excel', async () => {
    const { wrapper } = await mountWith({ 'GET /api/articles/code-conversion': [200, proposals] })
    const button = wrapper.findAll('button').find((candidate) => candidate.text() === 'Exporteer naar Excel')
    expect(button).toBeDefined()
    await button?.trigger('click')
    await flushPromises()
    expect(savedFiles.names[0]).toMatch(/^artikelcodes-omzetten-\d{4}-\d{2}-\d{2}\.xlsx$/)
  })
})
