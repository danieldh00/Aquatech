import { afterEach, beforeEach, describe, expect, it } from 'vitest'

import { stubDialogMethods } from '@/__tests__/dialog-stub'
import { askConfirm } from '@/components/ui/ask-confirm'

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
