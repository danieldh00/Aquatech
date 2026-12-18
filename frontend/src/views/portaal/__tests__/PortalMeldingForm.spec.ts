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

const api = await import('@/api/meldingen')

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
})
