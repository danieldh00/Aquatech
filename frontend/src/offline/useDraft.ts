import { ref, watch, type Ref } from 'vue'

import { OFFLINE_PREFIX, readStored, removeStored, writeStored, type Cached } from './queue'
import { userId } from './pending'

/**
 * Keeps what is typed on a screen on this device, so it is back after the app was closed (Melding: TAK-0542). Per user
 * and per name (a work order has one of its own); signing out removes it with the other offline copies (session.ts).
 */
export interface DraftOptions<T> {
  /** What is typed now (plain data), or null when there is nothing worth keeping. */
  read: () => T | null
  /** Puts a kept draft back on the screen. */
  restore: (value: T) => void
}

export interface Draft<T> {
  /** When the draft on the screen was kept (ISO), or null when nothing was put back: for DraftNotice. */
  restoredAt: Ref<string | null>
  /** The kept draft of this name, without putting it on the screen. */
  peek: (name: string) => Cached<T> | null
  /** Throws away the kept draft of this name. */
  remove: (name: string) => void
  /** Puts the draft of this name back, if there is one, and keeps what is typed from now on. True when put back. */
  open: (name: string) => boolean
  /** Saved or thrown away. */
  clear: () => void
  /** Stops keeping, for a screen that goes on with something else; the draft itself stays. */
  close: () => void
}

export function useDraft<T>(options: DraftOptions<T>): Draft<T> {
  const restoredAt = ref<string | null>(null)
  let current: { key: string; user: string; text: string } | null = null
  const keyOf = (name: string): string => `${OFFLINE_PREFIX}concept:${userId()}:${name}`
  const typed = (): string => JSON.stringify(options.read())
  const peek = (name: string): Cached<T> | null => (userId() === '' ? null : readStored<Cached<T> | null>(keyOf(name), null))

  function close(): void {
    current = null
    restoredAt.value = null
  }

  watch(typed, (text) => {
    // After signing out nothing is written any more: the next person on this device must not find it.
    if (current === null || current.text === text || current.user !== userId()) return
    current.text = text
    if (text === 'null') {
      removeStored(current.key)
      restoredAt.value = null
    } else writeStored(current.key, { at: new Date().toISOString(), value: JSON.parse(text) as T })
  })

  return {
    restoredAt,
    peek,
    remove(name) { removeStored(keyOf(name)) },
    open(name) {
      close()
      if (userId() === '') return false
      const found = peek(name)
      if (found !== null) options.restore(found.value)
      current = { key: keyOf(name), user: userId(), text: typed() }
      restoredAt.value = found?.at ?? null
      return found !== null
    },
    clear() {
      if (current !== null) removeStored(current.key)
      restoredAt.value = null
    },
    close,
  }
}
