import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, expect, it, vi } from 'vitest'

import { uploadContentImage } from '@/api/webshop-content'
import { resizedImage } from '@/utils/resize-image'

import ImagePicker from '../ImagePicker.vue'

vi.mock('@/api/webshop-content', async (original) => ({ ...await original<object>(), uploadContentImage: vi.fn(() => Promise.resolve({ image: { id: 'i1' }, images: [] })) }))
vi.mock('@/utils/resize-image', () => ({ resizedImage: vi.fn() }))

/** Chooses a file in the picker and waits for the upload. */
async function choose(file: File): Promise<ReturnType<typeof mount>> {
  const wrapper = mount(ImagePicker, { props: { modelValue: '', images: [], assets: [] } })
  const input = wrapper.get('input[type="file"]')
  Object.defineProperty(input.element, 'files', { value: [file] })
  await input.trigger('change')
  await flushPromises()
  return wrapper
}

beforeEach(() => { vi.clearAllMocks() })

it('makes a photo at most 2000 pixels before it goes up (TAK-0546)', async () => {
  const photo = new File(['groot'], 'foto.jpg', { type: 'image/jpeg' })
  const small = new File(['klein'], 'foto.jpg', { type: 'image/jpeg' })
  vi.mocked(resizedImage).mockResolvedValue(small)
  const wrapper = await choose(photo)

  expect(resizedImage).toHaveBeenCalledWith(photo, 2000)
  expect(vi.mocked(uploadContentImage).mock.calls[0]?.[0]).toBe(small)
  expect(wrapper.emitted('update:modelValue')).toEqual([['media:i1']])
})

it.each(['image/png', 'image/webp'])('sends %s unchanged, so a transparent background stays (TAK-0546)', async (type) => {
  const logo = new File(['logo'], 'logo', { type })
  await choose(logo)

  expect(resizedImage).not.toHaveBeenCalled()
  expect(vi.mocked(uploadContentImage).mock.calls[0]?.[0]).toBe(logo)
})
