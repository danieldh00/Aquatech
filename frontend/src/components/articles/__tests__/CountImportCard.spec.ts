import { flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

import { fakeApi, owner, stubFetch } from '@/__tests__/fake-api'
import { refreshSession, resetSessionForTests } from '@/session'

import { saveFile } from '@/utils/save-file'

import CountImportCard from '../CountImportCard.vue'

vi.mock('@/utils/save-file', () => ({ saveFile: vi.fn() }))

function button(wrapper: VueWrapper, label: string) {
  const found = wrapper.findAll('button').find((candidate) => candidate.text() === label)
  if (!found) throw new Error(`Geen knop "${label}"`)
  return found
}

const preview = {
  counts: { wijzigt: 1, ongewijzigd: 0, overgeslagen: 1, fout: 1 },
  totals: { value_difference_cents: -200, without_price: 0 },
  rows: [
    { line: 2, code: 'A.1', name: 'Artikel A.1', status: 'wijzigt', problems: [], warnings: [], changes: [{ label: 'Voorraad', from: '10', to: '8' }], value_difference_cents: -200 },
    { line: 3, code: 'B.1', name: 'Artikel B.1', status: 'overgeslagen', problems: [], warnings: [], changes: [], value_difference_cents: null },
    { line: 4, code: 'X.1', name: '', status: 'fout', problems: ['Artikelcode X.1 bestaat niet.'], warnings: [], changes: [], value_difference_cents: null },
  ],
}

async function chooseFile(wrapper: VueWrapper) {
  const input = wrapper.get('[data-test="count-file"]')
  Object.defineProperty(input.element, 'files', { value: [new File(['x'], 'telling.xlsx')], configurable: true })
  await input.trigger('change')
}

/** Signs in a user with exactly these rights. */
async function signIn(...rights: string[]) {
  resetSessionForTests()
  await refreshSession(fakeApi({ 'GET /api/me': [200, { ...owner, rights }] }))
}

describe('CountImportCard', () => {
  beforeEach(() => signIn('voorraad.bewerken', 'voorraad.correctie', 'gegevens.inkoopprijzen'))

  afterEach(() => {
    vi.unstubAllGlobals()
    document.body.innerHTML = ''
  })

  it('checks the file first and books only after the articles with errors are skipped', async () => {
    const calls = stubFetch({ 'POST /api/stock/count-import': [200, preview] })
    const wrapper = mount(CountImportCard, { attachTo: document.body })
    await chooseFile(wrapper)
    await button(wrapper, 'Telling controleren').trigger('click')
    await flushPromises()

    expect(calls).toContain('POST /api/stock/count-import')
    expect(wrapper.text()).toContain('Voorraad: 10 wordt 8')
    expect(wrapper.text()).toContain('Artikelcode X.1 bestaat niet.')
    expect(wrapper.get('[data-test="count-value"]').text()).toContain('Waardeverschil')
    vi.mocked(saveFile).mockClear()
    await button(wrapper, 'Foutenbestand downloaden').trigger('click')
    await flushPromises()
    expect(saveFile).toHaveBeenCalledTimes(1)
    expect(button(wrapper, '1 artikelen boeken').attributes('disabled')).toBeDefined()
    await wrapper.get('[data-test="skip-errors"]').setValue(true)
    expect(button(wrapper, '1 artikelen boeken').attributes('disabled')).toBeUndefined()

    // Another file: skipping its errors is a new choice.
    await chooseFile(wrapper)
    await button(wrapper, 'Telling controleren').trigger('click')
    await flushPromises()
    expect(button(wrapper, '1 artikelen boeken').attributes('disabled')).toBeDefined()
    await wrapper.get('[data-test="skip-errors"]').setValue(true)

    stubFetch({ 'POST /api/stock/count-import': [200, { updated: 1, skipped: 2, unchanged: 0, failed: [] }] })
    await button(wrapper, '1 artikelen boeken').trigger('click')
    await flushPromises()
    expect(wrapper.text()).toContain('1 artikelen bijgewerkt')
  })

  it('shows the problem with the file itself', async () => {
    stubFetch({ 'POST /api/stock/count-import': [422, { message: 'In het bestand ontbreken de kolommen: Geteld aantal.', errors: { file: ['In het bestand ontbreken de kolommen: Geteld aantal.'] } }] })
    const wrapper = mount(CountImportCard, { attachTo: document.body })
    await chooseFile(wrapper)
    await button(wrapper, 'Telling controleren').trigger('click')
    await flushPromises()

    expect(wrapper.text()).toContain('ontbreken de kolommen: Geteld aantal')
  })

  it('downloads the count sheet and shows an error when that fails', async () => {
    vi.mocked(saveFile).mockClear()
    const calls = stubFetch({ 'GET /api/stock/count-sheet': [200, 'x'] })
    const wrapper = mount(CountImportCard, { attachTo: document.body })
    await flushPromises()
    await button(wrapper, 'Tellijst downloaden').trigger('click')
    await flushPromises()
    expect(calls).toContain('GET /api/stock/count-sheet')
    expect(saveFile).toHaveBeenCalledTimes(1)

    stubFetch({ 'GET /api/stock/count-sheet': [422, { message: 'Categorie niet gevonden.' }] })
    await button(wrapper, 'Tellijst downloaden').trigger('click')
    await flushPromises()
    expect(wrapper.text()).toContain('Er ging iets mis')
  })
})
