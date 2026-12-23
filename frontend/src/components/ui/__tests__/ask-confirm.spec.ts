import { afterEach, beforeEach, describe, expect, it } from 'vitest'

import { stubDialogMethods } from '@/__tests__/dialog-stub'
import { askConfirm, askText } from '@/components/ui/ask-confirm'

let restore: () => void
beforeEach(() => { restore = stubDialogMethods() })
afterEach(() => { restore() })

const press = (name: string): void => {
  const buttons = [...document.querySelectorAll<HTMLButtonElement>('dialog[open] button')]
  buttons.find((entry) => entry.textContent.trim() === name)?.click()
}

describe('askConfirm (TAK-0442)', () => {
  it.each([['Verwijderen', true], ['Annuleren', false]])('answers "%s" with %s and removes the dialog', async (name, answer) => {
    const asked = askConfirm({ title: 'Pagina verwijderen', text: 'Zeker weten?', confirm: 'Verwijderen', danger: true })
    expect(document.querySelector('dialog[open]')?.textContent).toContain('Zeker weten?')
    press(name)
    expect(await asked).toBe(answer)
    expect(document.querySelector('dialog')).toBeNull()
  })

  it('means no when the user leaves the screen with the back button', async () => {
    const asked = askConfirm({ title: 'Pagina verlaten', text: 'Doorgaan?', confirm: 'Doorgaan' })
    window.dispatchEvent(new PopStateEvent('popstate'))
    expect(await asked).toBe(false)
    expect(document.querySelector('dialog')).toBeNull()
  })

  it('means no when the browser itself closes the dialog', async () => {
    const asked = askConfirm({ title: 'Pagina verlaten', text: 'Doorgaan?', confirm: 'Doorgaan' })
    document.querySelector('dialog[open]')?.dispatchEvent(new Event('close'))
    expect(await asked).toBe(false)
    expect(document.querySelector('dialog')).toBeNull()
  })
})

describe('askText (TAK-0453)', () => {
  const type = (text: string): HTMLInputElement => {
    const input = document.querySelector<HTMLInputElement>('dialog[open] input')
    if (input === null) throw new Error('no input')
    input.value = text
    input.dispatchEvent(new Event('input'))
    return input
  }
  const question = { title: 'Schaal instellen', text: 'Gemeten lijn: 3,20.', label: 'Lengte in meters', confirm: 'Instellen', cancel: 'Overslaan' }

  it('gives the typed text for the button and for Enter', async () => {
    const byButton = askText(question)
    type('12,5')
    press('Instellen')
    expect(await byButton).toBe('12,5')
    const byEnter = askText(question)
    type('8').dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter' }))
    expect(await byEnter).toBe('8')
    expect(document.querySelector('dialog')).toBeNull()
  })

  it('gives the value it started with, and null for the cancel button', async () => {
    const unchanged = askText({ ...question, value: 'https://' })
    press('Instellen')
    expect(await unchanged).toBe('https://')
    const cancelled = askText(question)
    type('9')
    press('Overslaan')
    expect(await cancelled).toBeNull()
  })
})
