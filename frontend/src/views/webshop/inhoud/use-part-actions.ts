import { nextTick, ref } from 'vue'

import { ApiError } from '@/api/errors'
import { runContentAction, type ContentView } from '@/api/webshop-content'
import { askConfirm } from '@/components/ui/ask-confirm'

/**
 * The buttons under a part of the webshop content, as in the old screen: saving stores the draft, publishing saves
 * first, preview saves and opens the shop with `?voorbeeld=1` in a new tab, discard and revert ask first. Every outcome hands the
 * new state to the screen.
 */
export type PartAction = 'save' | 'preview' | 'publish' | 'discard' | 'revert'

const DONE: Record<Exclude<PartAction, 'preview'>, string> = {
  save: 'Concept opgeslagen',
  publish: 'Gepubliceerd: de wijziging staat nu live',
  discard: 'Concept weggegooid',
  revert: 'Vorige versie teruggezet',
}

/** Asks before an action that cannot be undone: discarding loses the draft, and the previous version goes live at once. */
export async function confirmPartAction(action: string): Promise<boolean> {
  if (action === 'discard') return askConfirm({ title: 'Concept weggooien', text: 'Je wijzigingen sinds de laatste publicatie gaan verloren.', confirm: 'Weggooien', danger: true })
  if (action === 'revert') return askConfirm({ title: 'Vorige versie terugzetten', text: 'De vorige versie staat dan meteen live in de webshop. Wijzigingen die je nog niet publiceerde gaan verloren.', confirm: 'Terugzetten', danger: true })
  return true
}

export function usePartActions(options: {
  /** `site`, `menu` or `page:<slug>`. */
  part: () => string
  /** Saves the draft as it is in the form. */
  save: () => Promise<ContentView>
  /** The shop path to preview, relative to the shop root (empty = home page). */
  previewPath: () => string
  adopt: (view: ContentView) => void
  notify: (message: string) => void
  /** The action succeeded and the screen has the new state: the form shows what the server holds now. */
  settled: (action: PartAction) => void
}) {
  const busy = ref(false)
  const error = ref<string | null>(null)

  async function act(action: PartAction): Promise<boolean> {
    if (!await confirmPartAction(action)) return false
    error.value = null
    busy.value = true
    const tab = action === 'preview' ? window.open('about:blank', '_blank') : null
    try {
      if (action === 'save' || action === 'publish' || action === 'preview') options.adopt(await options.save())
      if (action === 'preview') {
        if (tab) tab.location.href = `/${options.previewPath()}?voorbeeld=1`
        await nextTick()
        options.settled(action)
        return true
      }
      if (action !== 'save') options.adopt(await runContentAction(options.part(), action))
      await nextTick()
      options.settled(action)
      options.notify(DONE[action])
      return true
    } catch (caught) {
      tab?.close()
      error.value = caught instanceof ApiError ? caught.userMessage : 'Er ging iets mis.'
      return false
    } finally {
      busy.value = false
    }
  }

  return { busy, error, act }
}
