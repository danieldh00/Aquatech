import { h, render, type VNode } from 'vue'

import UiButton from './UiButton.vue'
import UiDialog from './UiDialog.vue'
import UiField from './UiField.vue'
import UiInput from './UiInput.vue'

interface Question {
  title: string
  text: string
  /** Text of the button that goes on. */
  confirm: string
  /** Text of the other button; "Annuleren" when left out. */
  cancel?: string
  danger?: boolean
}

/**
 * Shows a question in the app's own dialog. Leaving the screen with the back button, or a close by the browser itself
 * (a second Escape in a row), counts as the cancel button.
 */
function ask(question: Question, finished: (confirmed: boolean) => void, field?: (confirm: () => void) => VNode): void {
  const host = document.createElement('div')
  document.body.append(host)
  const finish = (confirmed: boolean): void => {
    window.removeEventListener('popstate', cancel)
    render(null, host)
    host.remove()
    finished(confirmed)
  }
  const cancel = (): void => { finish(false) }
  const confirm = (): void => { finish(true) }
  window.addEventListener('popstate', cancel)
  render(h(UiDialog, { open: true, title: question.title, 'onUpdate:open': cancel }, {
    default: () => [h('p', question.text), field?.(confirm)],
    actions: () => [
      h(UiButton, { autofocus: field === undefined, onClick: cancel }, () => question.cancel ?? 'Annuleren'),
      h(UiButton, { variant: question.danger ? 'danger' : 'primary', onClick: confirm }, () => question.confirm),
    ],
  }), host)
}

/**
 * Asks a yes/no question in the app's own dialog, in place of the browser's `confirm` (Melding: TAK-0442). Resolves
 * true for the confirm button and false for the cancel button.
 */
export function askConfirm(question: Question): Promise<boolean> {
  return new Promise((resolve) => { ask(question, resolve) })
}

/**
 * Asks for one line of text in the app's own dialog, in place of the browser's `prompt` (Melding: TAK-0453). Resolves
 * the text for the confirm button or Enter, and null for the cancel button.
 */
export function askText(question: Question & { label: string; value?: string; inputmode?: 'decimal' | 'url' }): Promise<string | null> {
  return new Promise((resolve) => {
    let value = question.value ?? ''
    ask(question, (confirmed) => { resolve(confirmed ? value : null) }, (confirm) => h(UiField, { label: question.label }, {
      default: ({ id }: { id: string }) => h(UiInput, {
        id,
        modelValue: value,
        inputmode: question.inputmode,
        autofocus: true,
        'onUpdate:modelValue': (text: string) => { value = text },
        onKeydown: (event: KeyboardEvent) => {
          if (event.key !== 'Enter' || event.isComposing) return
          event.preventDefault()
          confirm()
        },
      }),
    }))
  })
}
