import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { stubFetch } from '@/__tests__/fake-api'

import LeverancierTrackView from '../LeverancierTrackView.vue'

/** The page where a supplier enters tracking links (Melding: TAK-0650). */

const token = 'a'.repeat(32)
const show = 'GET /api/public/tracking'
const send = 'POST /api/public/tracking'
const order = { number: 'IO2027-0001', company: 'AquaTech Service' }

async function open(hash: string) {
  window.location.hash = hash
  const wrapper = mount(LeverancierTrackView, { attachTo: document.body })
  await flushPromises()
  return wrapper
}

afterEach(() => {
  vi.unstubAllGlobals()
  window.location.hash = ''
  document.body.innerHTML = ''
})

describe('LeverancierTrackView', () => {
  it('sends one link per parcel', async () => {
    const calls = stubFetch({ [show]: [200, order], [send]: [200, { ok: true }] })
    const wrapper = await open(`#t=${token}`)
    expect(wrapper.text()).toContain('Tracking for purchase order IO2027-0001')
    await wrapper.findAll('button').find((button) => button.text() === '+ Add another parcel')?.trigger('click')
    await wrapper.findAll('button').find((button) => button.text() === '+ Add another parcel')?.trigger('click')
    const fields = wrapper.findAll('input')
    expect(fields).toHaveLength(3)
    await fields[0]?.setValue(' https://www.dhl.com/?id=123456 ')
    await fields[2]?.setValue('https://tracking.dpd.de/parcel/052123456789')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(calls.sent(send)).toEqual({ parcels: [{ link: 'https://www.dhl.com/?id=123456', number: '' }, { link: 'https://tracking.dpd.de/parcel/052123456789', number: '' }] })
    expect(wrapper.text()).toContain('Thank you.')
  })

  it('checks the links and shows a refusal at the right parcel', async () => {
    const calls = stubFetch({ [show]: [200, order], [send]: [422, { message: 'x', errors: { 'parcels.0.link': ['This is not a valid link.'] } }] })
    const wrapper = await open(`#t=${token}`)
    await wrapper.get('form').trigger('submit')
    expect(wrapper.text()).toContain('Paste a tracking link.')
    await wrapper.get('input').setValue('http://www.dhl.com/x')
    await wrapper.get('form').trigger('submit')
    expect(wrapper.text()).toContain('It must start with https://')
    expect(calls).not.toContain(send)
    await wrapper.get('input').setValue('https://10.0.0.1/x')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(wrapper.text()).toContain('This is not a valid link.')
  })

  it('asks for the tracking number only at the link that does not hold one', async () => {
    const routes: Record<string, [number, unknown]> = { [show]: [200, order], [send]: [422, { message: 'x', errors: { 'parcels.1.number': ['Please enter it here.'] } }] }
    const calls = stubFetch(routes)
    const wrapper = await open(`#t=${token}`)
    await wrapper.findAll('button').find((button) => button.text() === '+ Add another parcel')?.trigger('click')
    await wrapper.findAll('input')[0]?.setValue('https://www.dhl.com/?id=123456')
    await wrapper.findAll('input')[1]?.setValue('https://secure.dhlecommerce.nl/lnk/CID123')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(wrapper.text()).toContain('Tracking number of parcel 2')
    expect(wrapper.text()).toContain('Please enter it here.')
    routes[send] = [200, { ok: true }]
    await wrapper.findAll('input')[2]?.setValue(' JVGL0612345600000001 ')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(calls.sent(send)).toEqual({ parcels: [{ link: 'https://www.dhl.com/?id=123456', number: '' }, { link: 'https://secure.dhlecommerce.nl/lnk/CID123', number: 'JVGL0612345600000001' }] })
    expect(wrapper.text()).toContain('Thank you.')
  })

  it('says the same for a wrong and a missing link', async () => {
    const calls = stubFetch({ [show]: [404, { message: 'Not found' }] })
    expect((await open(`#t=${token}`)).text()).toContain('This link does not work any more.')
    expect((await open('')).text()).toContain('This link does not work any more.')
    expect(calls).toHaveLength(1)
  })
})
