import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { stubDialogMethods } from '@/__tests__/dialog-stub'
import { signIn, stubFetch } from '@/__tests__/fake-api'
import { movementsPath } from '@/api/stock'
import { saveFile } from '@/utils/save-file'

import MutatiesView from '../MutatiesView.vue'

vi.mock('@/utils/save-file', () => ({ saveFile: vi.fn() }))

const page = { data: [], total: 0, page: 1, per_page: 50 }

describe('MutatiesView', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    vi.clearAllMocks()
  })

  it('downloads the Excel with the chosen period and kind, not one page', async () => {
    const calls = stubFetch({
      [`GET ${movementsPath()}`]: [200, page],
      'GET /api/stock/movements/export?kind=correctie&from=2026-12-01': [200, { x: 1 }],
    })
    const wrapper = mount(MutatiesView, { attachTo: document.body })
    await flushPromises()
    await wrapper.get('select').setValue('correctie')
    await wrapper.get('input[type="date"]').setValue('2026-12-01')
    await flushPromises()
    await wrapper.findAll('button').find((button) => button.text() === 'Exporteer naar Excel')?.trigger('click')
    await flushPromises()
    expect(calls).toContain('GET /api/stock/movements/export?kind=correctie&from=2026-12-01')
    expect(saveFile).toHaveBeenCalledTimes(1)
  })

  it('shows a readable error when the export fails', async () => {
    stubFetch({ [`GET ${movementsPath()}`]: [200, page] })
    const wrapper = mount(MutatiesView, { attachTo: document.body })
    await flushPromises()
    await wrapper.findAll('button').find((button) => button.text() === 'Exporteer naar Excel')?.trigger('click')
    await flushPromises()
    expect(saveFile).not.toHaveBeenCalled()
    expect(wrapper.text()).toContain('konden niet worden geladen')
  })

  it('opens the files of a receipt, and only a receipt has them', async () => {
    const restore = stubDialogMethods()
    await signIn()
    const id = '0193a1c2-7d4e-7f00-8a00-0000000f0002'
    const receipt = {
      id, article_id: '0193a1c2-7d4e-7f00-8a00-0000000e0006', code: 'KBI.20', name: 'Koppeling', unit: 'st', kind: 'ontvangst', quantity: '12', balance: '12', source: 'handmatig', note: null,
      user_name: 'Eigenaar', created_at: '2026-12-10T09:30:00+01:00', files: 2,
    }
    const calls = stubFetch({
      [`GET ${movementsPath()}`]: [200, { ...page, data: [receipt, { ...receipt, id: '0193a1c2-7d4e-7f00-8a00-0000000f0003', kind: 'correctie', files: undefined }], total: 2 }],
      [`GET /api/stock/files/movements/${id}`]: [200, { data: [] }],
    })
    const wrapper = mount(MutatiesView, { attachTo: document.body })
    await flushPromises()
    const buttons = wrapper.findAll('[data-test="movement-files"]')
    expect(buttons.map((button) => button.text())).toEqual(['2 bestanden'])
    await buttons[0]?.trigger('click')
    await flushPromises()
    expect(calls).toContain(`GET /api/stock/files/movements/${id}`)
    await wrapper.get('[data-test="files-close"]').trigger('click')
    await flushPromises()
    // Nothing changed, so the list is not asked for again.
    expect(calls.filter((call) => call === `GET ${movementsPath()}`)).toHaveLength(1)
    restore()
  })
})
