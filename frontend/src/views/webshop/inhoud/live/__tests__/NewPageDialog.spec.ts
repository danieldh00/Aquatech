import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

import { stubDialogMethods } from '@/__tests__/dialog-stub'
import { ApiError } from '@/api/errors'
import { savePage, type ContentView } from '@/api/webshop-content'

import NewPageDialog from '../NewPageDialog.vue'

vi.mock('@/api/webshop-content', async (original) => ({ ...await original<object>(), savePage: vi.fn() }))

const view = { pages: [], defaults: { legal: {} } } as unknown as ContentView

/** The browser closes the dialog itself at a second Escape in a row (Melding: TAK-0460). */
describe('NewPageDialog closed by the browser', () => {
  let restoreDialog: () => void

  beforeEach(() => { restoreDialog = stubDialogMethods() })
  afterEach(() => { restoreDialog() })

  async function setup() {
    const wrapper = mount(NewPageDialog, { props: { view, type: 'artikel' } })
    const dialog = wrapper.get<HTMLDialogElement>('dialog')
    await wrapper.get('input').setValue('Tuin sproeien')
    const closeByBrowser = async () => {
      dialog.element.close()
      await dialog.trigger('close')
    }
    return { wrapper, dialog, closeByBrowser }
  }

  it('tells the screen that it is closed', async () => {
    const { wrapper, closeByBrowser } = await setup()
    await closeByBrowser()
    expect(wrapper.emitted('close')).toHaveLength(1)
  })

  it('waits for a page that is being made, and comes back with the reason when that fails', async () => {
    let fail: (reason: unknown) => void = () => undefined
    vi.mocked(savePage).mockReturnValue(new Promise((_resolve, reject) => { fail = reject }))
    const { wrapper, dialog, closeByBrowser } = await setup()
    await wrapper.get('form').trigger('submit')
    await closeByBrowser()
    expect(wrapper.emitted('close')).toBeUndefined()
    fail(new ApiError('HTTP 500', 500, 'Er ging iets mis.'))
    await flushPromises()
    expect(dialog.element.open).toBe(true)
    expect(wrapper.text()).toContain('Er ging iets mis.')
  })
})
