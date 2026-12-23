import { h, render } from 'vue'

import UiButton from './UiButton.vue'
import UiDialog from './UiDialog.vue'

/**
 * Asks a yes/no question in the app's own dialog, in place of the browser's `confirm` (Melding: TAK-0442). Resolves
 * true for the confirm button and false for "Annuleren", leaving the screen with the back button, or a close by the browser
 * itself (a second Escape in a row).
 */
export function askConfirm(options: { title: string; text: string; confirm: string; danger?: boolean }): Promise<boolean> {
  return new Promise((resolve) => {
    const host = document.createElement('div')
    document.body.append(host)
    const finish = (answer: boolean): void => {
      window.removeEventListener('popstate', cancel)
      render(null, host)
      host.remove()
      resolve(answer)
    }
    const cancel = (): void => { finish(false) }
    window.addEventListener('popstate', cancel)
    render(h(UiDialog, { open: true, title: options.title, 'onUpdate:open': cancel }, {
      default: () => h('p', options.text),
      actions: () => [
        h(UiButton, { autofocus: true, onClick: cancel }, () => 'Annuleren'),
        h(UiButton, { variant: options.danger ? 'danger' : 'primary', onClick: () => { finish(true) } }, () => options.confirm),
      ],
    }), host)
  })
}
