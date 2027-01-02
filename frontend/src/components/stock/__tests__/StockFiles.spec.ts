import { flushPromises, mount, type DOMWrapper } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

import { stubDialogMethods } from '@/__tests__/dialog-stub'
import { ALL_RIGHTS } from '@/__tests__/all-rights'
import { signIn, stubFetch, type Routes } from '@/__tests__/fake-api'
import { fileProblem, pendingFile } from '@/api/stockFiles'
import { askConfirm as askConfirmDialog } from '@/components/ui/ask-confirm'

import StockFiles from '../StockFiles.vue'
import StockFilesDialog from '../StockFilesDialog.vue'

vi.mock('@/components/ui/ask-confirm', () => ({ askConfirm: vi.fn(() => Promise.resolve(true)) }))
const askConfirm = vi.mocked(askConfirmDialog)

const owner = { type: 'movements', id: '0193a1c2-7d4e-7f00-8a00-000000000009' } as const
const path = `/api/stock/files/movements/${owner.id}`
const row = (suffix: string, extra: Record<string, unknown> = {}) => ({
  id: `0193a1c2-7d4e-7f00-8a00-0000000000${suffix}`, block: 'inkoop', kind: 'pakbon', name: 'pakbon.pdf', size: 2048, created_at: '2027-01-02T10:00:00+01:00', by: 'Eigenaar', freight_invoice: null, ...extra,
})
const pdf = (name = 'pakbon.pdf') => new File(['%PDF-1.4'], name, { type: 'application/pdf' })

async function choose(input: Pick<DOMWrapper<Element>, 'element' | 'trigger'>, files: File[]): Promise<void> {
  Object.defineProperty(input.element, 'files', { value: files, configurable: true })
  await input.trigger('change')
}

async function mountWith(routes: Routes, props: Record<string, unknown> = {}) {
  const calls = stubFetch(routes)
  const wrapper = mount(StockFiles, { attachTo: document.body, props: { owner, ...props } })
  await flushPromises()
  return { wrapper, calls }
}

describe('StockFiles', () => {
  let restoreDialog: () => void
  beforeEach(async () => {
    restoreDialog = stubDialogMethods()
    await signIn()
  })
  afterEach(() => {
    restoreDialog()
    vi.unstubAllGlobals()
    vi.clearAllMocks()
    document.body.innerHTML = ''
  })

  it('shows purchase and freight apart, with a download link and the freight invoice it came from', async () => {
    const { wrapper } = await mountWith({ [`GET ${path}`]: [200, { data: [row('01'), row('02', { block: 'vracht', kind: 'vrachtfactuur', name: 'vf.pdf', freight_invoice: 'VF-1' })] }] })
    const purchase = wrapper.get('[data-test="files-inkoop"]')
    const freight = wrapper.get('[data-test="files-vracht"]')
    expect(purchase.get('a').attributes('href')).toBe('/api/stock/files/0193a1c2-7d4e-7f00-8a00-000000000001')
    expect(purchase.text()).toContain('Pakbon · 2 kB')
    expect(purchase.text()).not.toContain('vf.pdf')
    expect(freight.text()).toContain('vrachtfactuur VF-1')
    // That one is deleted at the freight invoice itself.
    expect(freight.text()).not.toContain('Verwijderen')
  })

  it('uploads the chosen files with their kind', async () => {
    const { wrapper, calls } = await mountWith({ [`GET ${path}`]: [200, { data: [] }], [`POST ${path}`]: [201, { data: [row('01')] }] })
    const purchase = wrapper.get('[data-test="files-inkoop"]')
    await choose(purchase.get('input[type="file"]'), [pdf()])
    expect((purchase.get('select').element as HTMLSelectElement).value).toBe('pakbon')
    await wrapper.get('[data-test="files-save-inkoop"]').trigger('click')
    await flushPromises()
    expect(calls.sent(`POST ${path}`)).toMatchObject({ block: 'inkoop', kind: 'pakbon' })
    expect(wrapper.find('[data-test="files-save-inkoop"]').exists()).toBe(false)
    expect(wrapper.emitted('changed')).toHaveLength(1)
  })

  it('takes a file that is dropped on the block', async () => {
    const { wrapper } = await mountWith({ [`GET ${path}`]: [200, { data: [] }] })
    await wrapper.get('[data-test="files-pick-vracht"]').trigger('drop', { dataTransfer: { files: [pdf('cmr 12.pdf')] } })
    expect((wrapper.get('[data-test="files-vracht"] select').element as HTMLSelectElement).value).toBe('vrachtbrief')
    expect(wrapper.find('[data-test="files-inkoop"] select').exists()).toBe(false)
  })

  it('keeps a refused file in sight with the reason', async () => {
    const { wrapper } = await mountWith(
      { [`GET ${path}`]: [200, { data: [] }], [`POST ${path}`]: [422, { message: 'x', errors: { file: ['Dit bestand is geen PDF.'] } }] },
      { start: [pendingFile(pdf(), 'inkoop')] },
    )
    expect(wrapper.text()).toContain('Niet bewaard: Dit bestand is geen PDF.')
    expect(wrapper.find('[data-test="files-save-inkoop"]').exists()).toBe(true)
    expect(wrapper.emitted('changed')).toBeUndefined()
  })

  it('deletes after a question, and only with the right', async () => {
    const routes: Routes = { [`GET ${path}`]: [200, { data: [row('01')] }], 'DELETE /api/stock/files/0193a1c2-7d4e-7f00-8a00-000000000001': [204] }
    const { wrapper, calls } = await mountWith(routes)
    askConfirm.mockResolvedValueOnce(false)
    await wrapper.get('button[aria-label="pakbon.pdf verwijderen"]').trigger('click')
    await flushPromises()
    expect(calls.some((call) => call.startsWith('DELETE'))).toBe(false)
    await wrapper.get('button[aria-label="pakbon.pdf verwijderen"]').trigger('click')
    await flushPromises()
    expect(calls).toContain('DELETE /api/stock/files/0193a1c2-7d4e-7f00-8a00-000000000001')

    await signIn(ALL_RIGHTS.filter((right) => right !== 'voorraad.volledig' && right !== 'voorraad.bewerken'))
    const reader = await mountWith(routes)
    expect(reader.wrapper.find('button').exists()).toBe(false)
    expect(reader.wrapper.text()).toContain('pakbon.pdf')
  })

  it('asks before the dialog closes with files that are not kept', async () => {
    stubFetch({ [`GET ${path}`]: [200, { data: [] }] })
    const wrapper = mount(StockFilesDialog, { attachTo: document.body, props: { title: 'Bestanden', owner } })
    await flushPromises()
    await choose(wrapper.get('input[type="file"]'), [pdf()])
    askConfirm.mockResolvedValueOnce(false)
    await wrapper.get('[data-test="files-close"]').trigger('click')
    await flushPromises()
    expect(wrapper.emitted('close')).toBeUndefined()
    await wrapper.get('[data-test="files-close"]').trigger('click')
    await flushPromises()
    expect(wrapper.emitted('close')).toEqual([[false]])
  })
})

describe('chosen files', () => {
  it('refuses another type and a file that is too large before sending', () => {
    expect(fileProblem(new File(['x'], 'macro.xlsm'))).toContain('.xlsx')
    const large = new File(['x'], 'scan.PDF')
    Object.defineProperty(large, 'size', { value: 10 * 1024 * 1024 + 1 })
    expect(fileProblem(large)).toContain('10 MB')
    expect(fileProblem(new File(['x'], 'foto.JPG'))).toBeNull()
  })

  it('falls back to the first kind, and to Overig for a kind it does not know', () => {
    expect(pendingFile(pdf('2026-118.pdf'), 'inkoop').kind).toBe('factuur')
    expect(pendingFile(pdf(), 'inkoop', 'proforma').kind).toBe('overig')
  })
})
