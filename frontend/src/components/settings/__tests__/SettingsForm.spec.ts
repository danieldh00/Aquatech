import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { stubFetch } from '@/__tests__/fake-api'
import { settingsMap } from '@/__tests__/settings-fixtures'

import SettingsForm from '../SettingsForm.vue'

describe('SettingsForm', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    document.body.innerHTML = ''
  })

  it('keeps other typed fields when a key is cleared (Melding: TAK-0394)', async () => {
    stubFetch({
      'GET /api/admin/settings': [200, { data: settingsMap }],
      'PUT /api/admin/settings': [200, { data: { ...settingsMap, anthropicApiKey: { ...settingsMap.anthropicApiKey, set: false, hint: null } } }],
    })
    const sections = [{ title: 'Test', fields: [{ key: 'mailSender', label: 'Afzender' }, { key: 'anthropicApiKey', label: 'Sleutel' }] }]
    const wrapper = mount(SettingsForm, { props: { sections }, attachTo: document.body })
    await flushPromises()
    const sender = wrapper.findAll('input').find((input) => (input.element as HTMLInputElement).value === 'info@voorbeeld.nl')
    await sender?.setValue('nieuw@voorbeeld.nl')
    await wrapper.findAll('button').find((button) => button.text() === 'Wissen')?.trigger('click')
    await flushPromises()
    expect(wrapper.text()).toContain('De sleutel is gewist.')
    expect((sender?.element as HTMLInputElement).value).toBe('nieuw@voorbeeld.nl')
  })

  it('takes the stored value for a field nobody typed in, so a later save does not write an old value back (Melding: TAK-0394)', async () => {
    const calls = stubFetch({
      'GET /api/admin/settings': [200, { data: settingsMap }],
      'PUT /api/admin/settings': [200, { data: { ...settingsMap, mailSender: { ...settingsMap.mailSender, value: 'collega@voorbeeld.nl' } } }],
    })
    const sections = [{ title: 'Test', fields: [{ key: 'mailSender', label: 'Afzender' }, { key: 'anthropicApiKey', label: 'Sleutel' }] }]
    const wrapper = mount(SettingsForm, { props: { sections }, attachTo: document.body })
    await flushPromises()
    const sender = wrapper.findAll('input').find((input) => (input.element as HTMLInputElement).value === 'info@voorbeeld.nl')
    await wrapper.findAll('button').find((button) => button.text() === 'Wissen')?.trigger('click')
    await flushPromises()
    expect((sender?.element as HTMLInputElement).value).toBe('collega@voorbeeld.nl')
    await wrapper.find('form').trigger('submit')
    await flushPromises()
    expect(wrapper.text()).toContain('Er is niets gewijzigd.')
    expect(calls.filter((call) => call.startsWith('PUT'))).toHaveLength(1)
  })
})
