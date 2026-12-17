import { flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { afterEach, describe, expect, it } from 'vitest'

import { stubFetch } from '@/__tests__/fake-api'

import SpecTransferCard from '../SpecTransferCard.vue'

/**
 * The button with this exact text.
 * @param wrapper the mounted card
 * @param label button text
 * @returns the button wrapper
 */
function button(wrapper: VueWrapper, label: string) {
  const found = wrapper.findAll('button').find((candidate) => candidate.text() === label)
  if (!found) throw new Error(`Geen knop "${label}"`)
  return found
}

/**
 * Chooses a file in the upload field.
 * @param wrapper the mounted card
 */
async function chooseFile(wrapper: VueWrapper) {
  const input = wrapper.get('input[type="file"]')
  Object.defineProperty(input.element, 'files', { value: [new File(['x'], 'specs.xlsx')], configurable: true })
  await input.trigger('change')
}

const preview = {
  rows: 3,
  change_count: 1,
  unchanged: 2,
  error_count: 0,
  changes: [{ code: 'P.1', attribute: 'Vermogen', old: '0,37', new: '0,55' }],
  errors: [],
}

describe('SpecTransferCard', () => {
  afterEach(() => {
    document.body.innerHTML = ''
  })

  it('shows a load error, checks the file and applies the changes', async () => {
    stubFetch({ 'GET /api/articles/catalogue': [500, { message: 'Serverfout' }], 'POST /api/articles/specs/import': [200, preview] })
    const wrapper = mount(SpecTransferCard, { attachTo: document.body })
    await flushPromises()
    expect(wrapper.find('.ui-alert, [role="alert"]').exists()).toBe(true)
    expect(button(wrapper, 'Downloaden').attributes('disabled')).toBeDefined()

    await chooseFile(wrapper)
    await button(wrapper, 'Controleren').trigger('click')
    await flushPromises()
    expect(wrapper.text()).toContain('3 regels gelezen')
    expect(wrapper.text()).toContain('0,55')

    stubFetch({ 'POST /api/articles/specs/import': [200, { changed: 1, error_count: 0 }] })
    await button(wrapper, '1 wijzigingen doorvoeren').trigger('click')
    await flushPromises()
    expect(wrapper.text()).toContain('1 wijzigingen doorgevoerd.')
  })

  it('blocks applying while the file has errors and shows the file problem', async () => {
    const withErrors = { ...preview, error_count: 1, errors: [{ line: 4, code: 'X', attribute: 'Vermogen', message: 'Onbekend artikel' }] }
    stubFetch({ 'GET /api/articles/catalogue': [500, { message: 'Serverfout' }], 'POST /api/articles/specs/import': [200, withErrors] })
    const wrapper = mount(SpecTransferCard, { attachTo: document.body })
    await flushPromises()
    await chooseFile(wrapper)
    await button(wrapper, 'Controleren').trigger('click')
    await flushPromises()
    expect(wrapper.text()).toContain('Onbekend artikel')
    expect(wrapper.text()).toContain('Los eerst de fouten op in het bestand.')
    expect(button(wrapper, '1 wijzigingen doorvoeren').attributes('disabled')).toBeDefined()

    stubFetch({ 'POST /api/articles/specs/import': [422, { message: 'Ongeldig', errors: { file: ['Dit is geen Excel-bestand.'] } }] })
    await chooseFile(wrapper)
    await button(wrapper, 'Controleren').trigger('click')
    await flushPromises()
    expect(wrapper.text()).toContain('Dit is geen Excel-bestand.')
  })
})
