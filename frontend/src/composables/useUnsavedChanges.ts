import { computed, inject, onBeforeUnmount, provide, ref, type ComputedRef, type InjectionKey, type Ref } from 'vue'
import { useRouter } from 'vue-router'

/**
 * Warning before leaving an edit screen with unsaved changes (Melding: TAK-0053). The screen calls
 * `provideUnsavedGuard()` once; every block with its own save button calls `useDirtyBlock(label, state)`. Leaving by menu,
 * link or the back button opens a dialog that names the blocks; closing or refreshing the tab gets the browser's own
 * prompt. A block is dirty when its state differs from the snapshot taken at the last `markClean()`, so changing a
 * field back removes the mark, and saving one block never touches the others.
 */

interface Registry {
  register(label: string, isDirty: () => boolean): () => void
}

const KEY: InjectionKey<Registry> = Symbol('unsaved-changes')

export interface UnsavedGuard {
  /** Registers a block of the screen itself; `useDirtyBlock` calls it. */
  register: Registry['register']
  /** Labels of the blocks that are dirty right now (each once, in registration order). */
  dirtyLabels: () => string[]
  /** Labels shown in the dialog, or null while no question is open. */
  asking: Ref<string[] | null>
  /** The user chose "Blijven". */
  stay: () => void
  /** The user chose "Verlaten zonder opslaan". */
  leave: () => void
}

/** Sets up the registry, the router guards and the beforeunload prompt for one screen. */
export function provideUnsavedGuard(): UnsavedGuard {
  const entries = new Map<symbol, { label: string; isDirty: () => boolean }>()
  const asking = ref<string[] | null>(null)
  let answer: ((leave: boolean) => void) | null = null

  function register(label: string, isDirty: () => boolean): () => void {
    const id = Symbol(label)
    entries.set(id, { label, isDirty })
    return () => entries.delete(id)
  }
  provide(KEY, { register })

  /** The labels of dirty blocks, without duplicates. */
  function dirtyLabels(): string[] {
    const labels: string[] = []
    for (const entry of entries.values()) {
      if (entry.isDirty() && !labels.includes(entry.label)) labels.push(entry.label)
    }
    return labels
  }

  /** Resolves true when the navigation may go on: nothing is dirty, or the user chose to leave. */
  function confirmLeave(): boolean | Promise<boolean> {
    const labels = dirtyLabels()
    if (labels.length === 0) return true
    answer?.(false)
    asking.value = labels
    return new Promise<boolean>((resolve) => {
      answer = resolve
    })
  }

  /** Closes the question and passes the choice to the waiting navigation. */
  function finish(leave: boolean): void {
    asking.value = null
    const resolve = answer
    answer = null
    resolve?.(leave)
  }

  // One global guard covers leaving and another id of the same screen (group to sub-article); it is removed on unmount.
  // (onBeforeRoute* would pull a second vue-router chunk into the main bundle, over the 50 KB budget.)
  const removeGuard = useRouter().beforeEach(() => confirmLeave())

  /** The browser's own prompt on refresh and closing the tab; the text cannot be changed. */
  function onBeforeUnload(event: BeforeUnloadEvent): void {
    if (dirtyLabels().length === 0) return
    // preventDefault alone triggers the prompt in current browsers.
    event.preventDefault()
  }
  window.addEventListener('beforeunload', onBeforeUnload)
  onBeforeUnmount(() => {
    window.removeEventListener('beforeunload', onBeforeUnload)
    removeGuard()
    answer?.(false)
  })

  return {
    register,
    dirtyLabels,
    asking,
    stay: () => {
      finish(false)
    },
    leave: () => {
      finish(true)
    },
  }
}

export interface DirtyBlock {
  /** True while the state differs from the last snapshot. */
  dirty: ComputedRef<boolean>
  /** Takes the current state as "saved"; call it after filling the block from the server. */
  markClean: () => void
}

/**
 * Registers a block with the screen's guard. `state` returns the values the block edits (plain data, JSON-serialisable).
 * Without a guard above (tests, other screens) the block still works and just reports its own dirty flag. The screen that
 * calls `provideUnsavedGuard()` passes its guard along for its own blocks: a component never injects what it provides.
 */
export function useDirtyBlock(label: string, state: () => unknown, guard?: UnsavedGuard): DirtyBlock {
  const baseline = ref<string | null>(null)
  const dirty = computed(() => baseline.value !== null && JSON.stringify(state()) !== baseline.value)
  const unregister = (guard ?? inject(KEY, null))?.register(label, () => dirty.value)
  onBeforeUnmount(() => unregister?.())
  return {
    dirty,
    markClean: () => {
      baseline.value = JSON.stringify(state())
    },
  }
}
