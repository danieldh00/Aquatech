import { flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

import { fakeApi, owner, stubFetch } from '@/__tests__/fake-api'
import { refreshSession, resetSessionForTests } from '@/session'

import ImportExportView from '../ImportExportView.vue'

function button(wrapper: VueWrapper, label: string) {
  const found = wrapper.findAll('button').find((candidate) => candidate.text() === label)
  if (!found) throw new Error(`Geen knop "${label}"`)
  return found
}

const preview = {
  unknown: ['Kleur'],
  counts: { nieuw: 1, wijzigt: 0, ongewijzigd: 0, fout: 1 },
  hidden: 0,
  rows: [
    { line: 2, sheet: '', status: 'nieuw', code: 'NIEUW.1', name: 'Nieuw', problems: [], changes: [] },
    { line: 3, sheet: '', status: 'fout', code: 'FOUT.1', name: 'Fout', problems: ['Kies een eenheid.'], changes: [] },
  ],
}

/** What the page reads for the choices of the export. */
const choices = {
  'GET /api/articles/export/choices': [200, { brands: ['Bosta', 'Unidelta'] }],
  'GET /api/articles/catalogue': [200, { brands: [], kinds: [], categories: [], suppliers: [], units: [], settings: null }],
} satisfies Parameters<typeof stubFetch>[0]

describe('ImportExportView', () => {
  beforeEach(async () => {
    resetSessionForTests()
    await refreshSession(fakeApi({ 'GET /api/me': [200, owner] }))
  })

  afterEach(() => {
    vi.unstubAllGlobals()
    document.body.innerHTML = ''
  })

  it('checks a file first and writes only after the wrong rows are skipped', async () => {
    const calls = stubFetch({ 'POST /api/articles/import': [200, preview] })
    const wrapper = mount(ImportExportView, { attachTo: document.body })
    const input = wrapper.get('input[type="file"]')
    Object.defineProperty(input.element, 'files', { value: [new File(['x'], 'artikelen.xlsx')] })
    await input.trigger('change')
    await button(wrapper, 'Controleren').trigger('click')
    await flushPromises()

    expect(calls).toContain('POST /api/articles/import')
    expect(wrapper.text()).toContain('Kies een eenheid.')
    expect(wrapper.text()).toContain('Kleur')
    expect(button(wrapper, '1 artikelen opslaan').attributes('disabled')).toBeDefined()
    await wrapper.get('.check input').setValue(true)
    expect(button(wrapper, '1 artikelen opslaan').attributes('disabled')).toBeUndefined()
  })

  it('shows the result after writing', async () => {
    stubFetch({ 'POST /api/articles/import': [200, { created: 2, updated: 1, skipped: 0, unchanged: 3, failed: [] }] })
    const wrapper = mount(ImportExportView, { attachTo: document.body })
    const input = wrapper.get('input[type="file"]')
    Object.defineProperty(input.element, 'files', { value: [new File(['x'], 'artikelen.xlsx')] })
    await input.trigger('change')
    // Writing only works after a check; the screen starts from a checked file, so check first.
    stubFetch({ 'POST /api/articles/import': [200, { ...preview, counts: { nieuw: 2, wijzigt: 1, ongewijzigd: 3, fout: 0 }, rows: [] }] })
    await button(wrapper, 'Controleren').trigger('click')
    await flushPromises()
    stubFetch({ 'POST /api/articles/import': [200, { created: 2, updated: 1, skipped: 0, unchanged: 3, failed: [] }] })
    await button(wrapper, '3 artikelen opslaan').trigger('click')
    await flushPromises()
    expect(wrapper.text()).toContain('2 nieuw, 1 bijgewerkt, 3 ongewijzigd, 0 overgeslagen.')
  })

  it('shows the message of the server when the file cannot be read', async () => {
    stubFetch({ 'POST /api/articles/import': [422, { message: 'Dit is geen Excel-bestand.', errors: { file: ['Dit is geen Excel-bestand.'] } }] })
    const wrapper = mount(ImportExportView, { attachTo: document.body })
    const input = wrapper.get('input[type="file"]')
    Object.defineProperty(input.element, 'files', { value: [new File(['x'], 'artikelen.xlsx')] })
    await input.trigger('change')
    await button(wrapper, 'Controleren').trigger('click')
    await flushPromises()
    expect(wrapper.text()).toContain('Dit is geen Excel-bestand.')
  })

  function choose(wrapper: VueWrapper, file: File) {
    const input = wrapper.get<HTMLInputElement>('input[type="file"]')
    Object.defineProperty(input.element, 'files', { value: [file], configurable: true })
    return input.trigger('change')
  }

  it('saves the file that was checked and starts a new file without skipping errors', async () => {
    const sent: string[] = []
    let answer: (response: Response) => void = () => undefined
    vi.stubGlobal('fetch', async (_url: string, init: { body: FormData }) => {
      sent.push(await (init.body.get('file') as File).text())
      if (init.body.get('apply') === null) return new Promise<Response>((resolve) => (answer = resolve))
      return new Response(JSON.stringify({ created: 1, updated: 0, skipped: 1, unchanged: 0, failed: [] }), { status: 200 })
    })
    const wrapper = mount(ImportExportView, { attachTo: document.body })
    const input = wrapper.get<HTMLInputElement>('input[type="file"]')
    await choose(wrapper, new File(['eerste'], 'a.xlsx'))
    await button(wrapper, 'Controleren').trigger('click')
    expect(input.element.disabled).toBe(true)
    // Another file that slips in while the check runs is not the one that is saved.
    Object.defineProperty(input.element, 'files', { value: [new File(['tweede'], 'b.xlsx')], configurable: true })
    await vi.waitFor(() => { expect(sent).toHaveLength(1) })
    answer(new Response(JSON.stringify(preview), { status: 200 }))
    await vi.waitFor(() => { expect(wrapper.text()).toContain('1 artikelen opslaan') })
    await wrapper.get('.check input').setValue(true)
    await button(wrapper, '1 artikelen opslaan').trigger('click')
    await vi.waitFor(() => { expect(wrapper.text()).toContain('1 nieuw, 0 bijgewerkt') })
    expect(sent).toEqual(['eerste', 'eerste'])

    await choose(wrapper, new File(['derde'], 'c.xlsx'))
    await button(wrapper, 'Controleren').trigger('click')
    await vi.waitFor(() => { expect(sent).toHaveLength(3) })
    answer(new Response(JSON.stringify(preview), { status: 200 }))
    await vi.waitFor(() => { expect(wrapper.text()).toContain('1 artikelen opslaan') })
    expect(button(wrapper, '1 artikelen opslaan').attributes('disabled')).toBeDefined()
  })

  it('asks to choose a file again when it changed on disk', async () => {
    const calls = stubFetch({ 'POST /api/articles/import': [200, preview] })
    const wrapper = mount(ImportExportView, { attachTo: document.body })
    const changed = new File(['x'], 'artikelen.xlsx')
    changed.arrayBuffer = () => Promise.reject(new DOMException('changed', 'NotReadableError'))
    await choose(wrapper, changed)
    await button(wrapper, 'Controleren').trigger('click')
    await flushPromises()

    expect(wrapper.text()).toContain('Het bestand is gewijzigd nadat je het koos. Kies het opnieuw.')
    expect(wrapper.text()).not.toContain('niet bereikbaar')
    expect(calls).not.toContain('POST /api/articles/import')
    expect(button(wrapper, 'Controleren').attributes('disabled')).toBeDefined()
  })

  it('exports everything, or what fits the chosen term, brand and category', async () => {
    const urls: string[] = []
    vi.stubGlobal('URL', Object.assign(URL, { createObjectURL: () => 'blob:x', revokeObjectURL: () => undefined }))
    vi.stubGlobal('fetch', (url: string) => {
      urls.push(url)
      if (url.endsWith('/choices')) return Promise.resolve(new Response(JSON.stringify({ brands: ['Bosta', 'Unidelta'] }), { status: 200 }))
      return Promise.resolve(new Response('PK', { status: 200 }))
    })
    const wrapper = mount(ImportExportView, { attachTo: document.body })
    await flushPromises()
    await button(wrapper, 'Exporteer alles naar Excel').trigger('click')
    await flushPromises()
    expect(urls[urls.length - 1]).toMatch(/\/api\/articles\/export$/)

    await wrapper.get('input[maxlength="100"]').setValue(' koppeling ')
    await button(wrapper, 'Exporteer selectie naar Excel').trigger('click')
    await flushPromises()
    expect(urls[urls.length - 1]).toMatch(/\/api\/articles\/export\?search=koppeling$/)
  })

  it('shows on which sheet a line is and that a large file is not shown whole', async () => {
    const rows = [
      { line: 4, sheet: '', status: 'wijzigt', code: 'A.1', name: 'A', problems: [], changes: [{ field: 'brand', label: 'Merk', from: '', to: 'Unidelta' }] },
      { line: 4, sheet: 'Leveranciers', status: 'nieuw', code: 'B.1', name: 'B', problems: [], changes: [{ field: 'supplier', label: 'Leveranciers', from: '', to: 'Bosta erbij (voorkeur)' }] },
    ]
    stubFetch({ ...choices, 'POST /api/articles/import': [200, { ...preview, hidden: 900, rows }] })
    const wrapper = mount(ImportExportView, { attachTo: document.body })
    await choose(wrapper, new File(['x'], 'artikelen.xlsx'))
    await button(wrapper, 'Controleren').trigger('click')
    await flushPromises()
    expect(wrapper.text()).toContain('Je ziet hier 2 regels')
    expect(wrapper.text()).toContain('Merk: (leeg) wordt Unidelta')
    expect(wrapper.text()).toContain('Bosta erbij (voorkeur)')
    expect(wrapper.text()).toContain('Wordt aangemaakt.')
  })

  it('goes on with the rest of a large file and adds the parts up', async () => {
    const parts = [
      { created: 1, updated: 2, skipped: 0, unchanged: 4, failed: [{ line: 3, message: 'Niet gelukt.' }], remaining: 2, next: 7 },
      { created: 0, updated: 2, skipped: 0, unchanged: 3, failed: [], remaining: 0, next: null },
    ]
    const sent: (FormDataEntryValue | null)[] = []
    vi.stubGlobal('fetch', (url: string, init?: RequestInit) => {
      const answer = url.endsWith('/choices') ? { brands: [] } : init?.body instanceof FormData && init.body.has('apply') ? parts[sent.push(init.body.get('from')) - 1] : { ...preview, counts: { ...preview.counts, fout: 0 } }
      return Promise.resolve(new Response(JSON.stringify(answer), { status: 200 }))
    })
    const wrapper = mount(ImportExportView, { attachTo: document.body })
    await choose(wrapper, new File(['x'], 'artikelen.xlsx'))
    await button(wrapper, 'Controleren').trigger('click')
    await flushPromises()
    await wrapper.findAll('button').find((item) => item.text().endsWith('opslaan'))?.trigger('click')
    await flushPromises()
    expect(sent).toEqual([null, '7'])
    expect(wrapper.text()).toContain('1 nieuw, 4 bijgewerkt, 7 ongewijzigd')
    expect(wrapper.text()).toContain('Niet gelukt.')
    expect(wrapper.text()).not.toContain('Bezig met opslaan')
  })
})
