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
  rows: [
    { line: 2, status: 'nieuw', code: 'NIEUW.1', name: 'Nieuw', problems: [], changes: [] },
    { line: 3, status: 'fout', code: 'FOUT.1', name: 'Fout', problems: ['Kies een eenheid.'], changes: [] },
  ],
}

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
})
