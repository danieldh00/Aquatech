import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { ApiError } from '@/api/errors'

import PortalMeldingForm from '../PortalMeldingForm.vue'

const created = { id: '0193a1c2-7d4e-7f00-8a00-000000000101', number: 'M-2026-0001' }

vi.mock('@/api/meldingen', () => ({
  createPortalMelding: vi.fn(),
  addPortalMeldingPhoto: vi.fn(),
  fetchPortalSeason: vi.fn(),
}))
vi.mock('@/utils/resize-image', () => ({ resizedImage: vi.fn(() => Promise.resolve(new Blob(['x']))) }))

vi.mock('@/api/klanten', () => ({ lookupAddress: vi.fn() }))

const api = await import('@/api/meldingen')
const klanten = await import('@/api/klanten')

/** Fills in the subject, the description and two photos. */
async function fill(wrapper: ReturnType<typeof mount>): Promise<void> {
  await wrapper.get('input[maxlength="200"]').setValue('Sproeiers doen het niet')
  await wrapper.get('textarea').setValue('Zone 2 geeft geen water meer sinds gisteren.')
  const input = wrapper.get('input[type="file"]')
  Object.defineProperty(input.element, 'files', { value: [new File(['a'], 'a.jpg'), new File(['b'], 'b.jpg')] })
  await input.trigger('change')
}

describe('PortalMeldingForm', () => {
  afterEach(() => {
    vi.clearAllMocks()
    document.body.innerHTML = ''
  })

  it('a retry after a failed photo never makes a second melding and sends only the missing photo (TAK-0122)', async () => {
    vi.mocked(api.createPortalMelding).mockResolvedValue(created as never)
    vi.mocked(api.addPortalMeldingPhoto)
      .mockResolvedValueOnce(created as never)
      .mockRejectedValueOnce(new ApiError('HTTP 500', 500, 'De server gaf een onverwacht antwoord.'))
      .mockResolvedValue(created as never)
    const wrapper = mount(PortalMeldingForm, { props: { installations: [], address: 'Dorpsstraat 1', phone: '', seasonKey: null }, attachTo: document.body })
    await fill(wrapper)

    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(wrapper.emitted('created')).toBeUndefined()

    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(api.createPortalMelding).toHaveBeenCalledTimes(1)
    expect(api.addPortalMeldingPhoto).toHaveBeenCalledTimes(3)
    expect(wrapper.emitted('created')).toEqual([['M-2026-0001']])
  })

  it('looks up only a complete postcode and never sends the address of an earlier answer (Melding: TAK-0395)', async () => {
    vi.useFakeTimers()
    try {
      vi.mocked(api.createPortalMelding).mockResolvedValue(created as never)
      const answers: ((value: unknown) => void)[] = []
      vi.mocked(klanten.lookupAddress).mockImplementation(() => new Promise((resolve) => { answers.push(resolve as (value: unknown) => void) }))
      const wrapper = mount(PortalMeldingForm, { props: { installations: [], address: 'Dorpsstraat 1', phone: '', seasonKey: null }, attachTo: document.body })
      await wrapper.get('input[maxlength="200"]').setValue('Sproeiers doen het niet')
      await wrapper.get('textarea').setValue('Zone 2 geeft geen water meer sinds gisteren.')
      const [postcode, number] = wrapper.findAll('.pt-row3 input')
      const address = () => (wrapper.get('input[readonly]').element as HTMLInputElement).value
      await number?.setValue('1')
      await postcode?.setValue('8071 A')
      await vi.advanceTimersByTimeAsync(600)
      expect(klanten.lookupAddress).not.toHaveBeenCalled()

      await postcode?.setValue('8071 AB')
      await vi.advanceTimersByTimeAsync(600)
      await number?.setValue('12')
      await vi.advanceTimersByTimeAsync(600)
      expect(klanten.lookupAddress).toHaveBeenCalledTimes(2)
      answers[1]?.({ found: true, text: 'Laan 12' })
      answers[0]?.({ found: true, text: 'Laan 1' })
      await flushPromises()
      expect(address()).toBe('Laan 12')

      await number?.setValue('13')
      await wrapper.get('form').trigger('submit')
      expect(api.createPortalMelding).not.toHaveBeenCalled()
      expect(wrapper.text()).toContain('Het adres is nog niet gevonden')

      await number?.setValue('')
      await postcode?.setValue('')
      expect(address()).toBe('Dorpsstraat 1')
    } finally {
      vi.useRealTimers()
    }
  })
})
