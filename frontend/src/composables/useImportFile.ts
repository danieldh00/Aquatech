import { ref, type Ref } from 'vue'

import { ApiError } from '@/api/errors'

export interface ImportFile {
  /** The file the user chose, or null. */
  file: Ref<File | null>
  /** The copy that was sent for the check. Saving sends this one, so nothing is written that was not checked. */
  checked: Ref<File | null>
  /** Handler for the `change` event of the file input. */
  pick: (event: Event) => void
  /** Reads the chosen file as it is on disk now, and keeps that copy as `checked`. */
  readForCheck: (chosen: File) => Promise<File>
}

/**
 * The Excel file of an import that is checked first and saved after that (Melding: TAK-0522). A browser refuses a file
 * that changed on disk after it was chosen, and `fetch` then only says that the network failed. So the file is read
 * here first; when that fails the input is emptied (choosing the same file again gives no `change` event otherwise) and
 * the user is asked to choose it again.
 */
export function useImportFile(): ImportFile {
  const file = ref<File | null>(null)
  const checked = ref<File | null>(null)
  let input: HTMLInputElement | null = null

  function pick(event: Event): void {
    input = event.target as HTMLInputElement
    file.value = input.files?.[0] ?? null
    checked.value = null
  }

  async function readForCheck(chosen: File): Promise<File> {
    checked.value = null
    try {
      const copy = new File([await chosen.arrayBuffer()], chosen.name, { type: chosen.type })
      checked.value = copy
      return copy
    } catch {
      file.value = null
      if (input !== null) input.value = ''
      throw new ApiError('The chosen file can no longer be read', 0, 'Het bestand is gewijzigd nadat je het koos. Kies het opnieuw.')
    }
  }

  return { file, checked, pick, readForCheck }
}
