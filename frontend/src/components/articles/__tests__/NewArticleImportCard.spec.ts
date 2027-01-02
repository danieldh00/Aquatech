import { flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

import { fakeApi, owner, stubFetch } from '@/__tests__/fake-api'
import { refreshSession, resetSessionForTests } from '@/session'

import NewArticleImportCard from '../NewArticleImportCard.vue'

function button(wrapper: VueWrapper, label: string) {
  const found = wrapper.findAll('button').find((candidate) => candidate.text() === label)
  if (!found) throw new Error(`Geen knop "${label}"`)
  return found
}

// As the server answers it: this import has one sheet and hides no rows, so `hidden` and `sheet` are not in it (TAK-0689).
const preview = {
  unknown: [],
  counts: { nieuw: 1, wijzigt: 1, ongewijzigd: 0, fout: 1 },
  rows: [
    { line: 2, status: 'nieuw', code: 'NIEUW.1', name: 'Nieuw', problems: [], changes: [] },
    { line: 3, status: 'wijzigt', code: 'BEST.1', name: 'Bestaand', problems: [], changes: [{ field: 'cost_price_cents', label: 'Inkoopprijs', from: '10,00', to: '12,00' }] },
    { line: 4, status: 'fout', code: 'FOUT.1', name: 'Fout', problems: ['Onbekende waarde "x" in de kolom Eenheid.'], changes: [] },
  ],
}

async function chooseFile(wrapper: VueWrapper): Promise<void> {
  const input = wrapper.get('input[type="file"]')
  Object.defineProperty(input.element, 'files', { value: [new File(['x'], 'nieuw.xlsx')], configurable: true })
  await input.trigger('change')
}

describe('NewArticleImportCard', () => {
  beforeEach(async () => {
    resetSessionForTests()
    await refreshSession(fakeApi({ 'GET /api/me': [200, owner] }))
  })

  afterEach(() => {
    vi.unstubAllGlobals()
    document.body.innerHTML = ''
  })

  it('checks first, shows old and new price, and writes only when wrong rows are skipped', async () => {
    const calls = stubFetch({
      'POST /api/articles/import-new': [200, preview],
    })
    const wrapper = mount(NewArticleImportCard, { attachTo: document.body })
    await chooseFile(wrapper)
    await button(wrapper, 'Nieuwe artikelen controleren').trigger('click')
    await flushPromises()

    expect(calls).toContain('POST /api/articles/import-new')
    expect(wrapper.text()).toContain('Inkoopprijs: 10,00 wordt 12,00')
    expect(wrapper.text()).toContain('Onbekende waarde')
    expect(button(wrapper, '2 regels opslaan').attributes('disabled')).toBeDefined()
    await wrapper.get('.skip').setValue(true)
    expect(button(wrapper, '2 regels opslaan').attributes('disabled')).toBeUndefined()

    await chooseFile(wrapper)
    await button(wrapper, 'Nieuwe artikelen controleren').trigger('click')
    await flushPromises()
    expect(button(wrapper, '2 regels opslaan').attributes('disabled')).toBeDefined()
  })

  it('shows the result after writing', async () => {
    const routes: Record<string, [number, unknown?]> = { 'POST /api/articles/import-new': [200, preview] }
    stubFetch(routes)
    const wrapper = mount(NewArticleImportCard, { attachTo: document.body })
    await chooseFile(wrapper)
    await button(wrapper, 'Nieuwe artikelen controleren').trigger('click')
    await flushPromises()
    routes['POST /api/articles/import-new'] = [200, { created: 1, updated: 1, skipped: 1, unchanged: 0, failed: [] }]
    await wrapper.get('.skip').setValue(true)
    await button(wrapper, '2 regels opslaan').trigger('click')
    await flushPromises()

    expect(wrapper.text()).toContain('1 nieuw, 1 inkoopprijs aangepast, 0 ongewijzigd, 1 overgeslagen.')
  })

  it('shows a file problem from the server', async () => {
    stubFetch({ 'POST /api/articles/import-new': [422, { message: 'x', errors: { file: ['In het bestand ontbreekt de kolom Eenheid.'] } }] })
    const wrapper = mount(NewArticleImportCard, { attachTo: document.body })
    await chooseFile(wrapper)
    await button(wrapper, 'Nieuwe artikelen controleren').trigger('click')
    await flushPromises()

    expect(wrapper.text()).toContain('ontbreekt de kolom Eenheid')
  })
})
