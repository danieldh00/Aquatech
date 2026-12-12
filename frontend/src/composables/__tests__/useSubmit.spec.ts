import { describe, expect, it } from 'vitest'

import { ApiError, ApiValidationError } from '@/api/errors'

import { useSubmit } from '../useSubmit'

describe('useSubmit', () => {
  it('returns true and clears errors on success', async () => {
    const form = useSubmit()
    await expect(form.run(() => Promise.resolve())).resolves.toBe(true)
    expect(form.error.value).toBeNull()
    expect(form.busy.value).toBe(false)
  })

  it('exposes field errors from a 422', async () => {
    const form = useSubmit()
    const ok = await form.run(() => Promise.reject(new ApiValidationError({ email: ['Onbekend.'] }, 'Controleer de invoer.')))
    expect(ok).toBe(false)
    expect(form.fieldError('email')).toBe('Onbekend.')
    expect(form.fieldError('password')).toBeUndefined()
    expect(form.error.value).toBe('Controleer de invoer.')
  })

  it('shows the Dutch message of other API errors', async () => {
    const form = useSubmit()
    await form.run(() => Promise.reject(new ApiError('x', 429, 'Te veel verzoeken.')))
    expect(form.error.value).toBe('Te veel verzoeken.')
  })

  it('rethrows programming errors', async () => {
    const form = useSubmit()
    await expect(form.run(() => Promise.reject(new TypeError('bug')))).rejects.toThrow('bug')
    expect(form.busy.value).toBe(false)
  })

  it('ignores a second submit while busy', async () => {
    const form = useSubmit()
    let release: () => void = () => undefined
    const first = form.run(() => new Promise<void>((resolve) => { release = resolve }))
    await expect(form.run(() => Promise.resolve())).resolves.toBe(false)
    release()
    await expect(first).resolves.toBe(true)
  })
})
