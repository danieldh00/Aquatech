import { ref, type Ref } from 'vue'

import { fetchSuppliers } from '@/api/suppliers'

/** The active suppliers as choices for a select; the Inkoop screens share this. At most 200, the API maximum. */
export interface SupplierOption {
  value: string
  label: string
}

export function useSupplierOptions(): { options: Ref<SupplierOption[]>; load: () => Promise<void> } {
  const options = ref<SupplierOption[]>([])

  async function load(): Promise<void> {
    const page = await fetchSuppliers({ status: 'actief', perPage: 200 })
    options.value = page.data.map((supplier) => ({ value: supplier.id, label: supplier.name }))
  }

  return { options, load }
}
