import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

import { stubDialogMethods } from '@/__tests__/dialog-stub'
import { stubFetch } from '@/__tests__/fake-api'

import GuestPrivacyDialog from '../GuestPrivacyDialog.vue'

/** TAK-0334: AVG for webshop guests without a customer card, by e-mail address. */
describe('GuestPrivacyDialog', () => {
  let restoreDialog: () => void

  beforeEach(() => {
    restoreDialog = stubDialogMethods()
  })

  afterEach(() => {
    vi.unstubAllGlobals()
    restoreDialog()
    document.body.innerHTML = ''
  })

  function mountDialog() {
    return mount(GuestPrivacyDialog, { attachTo: document.body, props: { open: true } })
  }

  it('keeps the erase button off until the address, the address again and the password are typed', async () => {
    const wrapper = mountDialog()
    const erase = wrapper.findAll('button').find((item) => item.text() === 'Definitief wissen')

    expect(erase?.attributes('disabled')).toBeDefined()
    const inputs = wrapper.findAll('input')
    await inputs[0]?.setValue('gast@example.com')
    await inputs[1]?.setValue('gast@example.com')
    await inputs[2]?.setValue('geheim')
    expect(erase?.attributes('disabled')).toBeUndefined()
  })

  it('erases by e-mail address and says so', async () => {
    const calls = stubFetch({ 'POST /api/customers/guest-anonymize': [200, { counts: { web_orders: 1, kept_invoices: 1 } }] })
    const wrapper = mountDialog()
    const inputs = wrapper.findAll('input')
    await inputs[0]?.setValue('gast@example.com')
    await inputs[1]?.setValue('gast@example.com')
    await inputs[2]?.setValue('geheim')

    await wrapper.find('form').trigger('submit')
    await flushPromises()

    expect(calls).toContain('POST /api/customers/guest-anonymize')
    expect(wrapper.find('[data-test="guest-erased"]').text()).toContain('geanonimiseerd')
  })

  it('shows what the server refuses, such as an open order', async () => {
    stubFetch({ 'POST /api/customers/guest-anonymize': [422, { message: 'x', errors: { email: ['Webshopbestelling nog niet verzonden of geannuleerd: WEB-1'] } }] })
    const wrapper = mountDialog()
    const inputs = wrapper.findAll('input')
    await inputs[0]?.setValue('gast@example.com')
    await inputs[1]?.setValue('gast@example.com')
    await inputs[2]?.setValue('geheim')

    await wrapper.find('form').trigger('submit')
    await flushPromises()

    expect(wrapper.text()).toContain('nog niet verzonden of geannuleerd')
    expect(wrapper.find('[data-test="guest-erased"]').exists()).toBe(false)
  })
})
