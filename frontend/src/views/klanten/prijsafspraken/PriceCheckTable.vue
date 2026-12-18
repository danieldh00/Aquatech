<script setup lang="ts">
import { ref } from 'vue'

import { checkCustomerPrices, splitCodes, type PriceCheck } from '@/api/price-agreements'
import { bpToPercent } from '@/api/webshop-settings'
import UiButton from '@/components/ui/UiButton.vue'
import UiField from '@/components/ui/UiField.vue'
import UiInput from '@/components/ui/UiInput.vue'
import { useSubmit } from '@/composables/useSubmit'
import { formatCents } from '@/utils/money'

/**
 * "Controle: prijs voor deze klant": type article codes and see gross price, customer price, which rule applied and
 * the margin. Staff only; a surcharge and a price below cost are marked.
 */

const props = defineProps<{ customerId: string }>()

const codes = ref('')
const result = ref<PriceCheck | null>(null)
const checking = useSubmit()

async function check(): Promise<void> {
  const list = splitCodes(codes.value)
  if (list.length === 0) return
  await checking.run(async () => {
    result.value = await checkCustomerPrices(props.customerId, list.slice(0, 50))
  })
}

function margin(bp: number | null): string {
  if (bp === null) return '–'
  return `${bp < 0 ? '−' : ''}${bpToPercent(Math.abs(bp))}%`
}
</script>

<template>
  <form
    class="check"
    novalidate
    @submit.prevent="check"
  >
    <UiField
      v-slot="field"
      label="Artikelcodes"
      hint="Een of meer codes, gescheiden door een komma of spatie."
      :error="checking.fieldError('codes') ?? checking.error.value ?? undefined"
    >
      <UiInput
        :id="field.id"
        v-model="codes"
        :described-by="field.describedBy"
        :invalid="field.invalid"
        autocomplete="off"
      />
    </UiField>
    <UiButton
      type="submit"
      :busy="checking.busy.value"
    >
      Controleren
    </UiButton>
  </form>
  <div
    v-if="result"
    class="check__result"
    data-layout-scroll-x
    tabindex="0"
    role="region"
    aria-label="Controle: prijs voor deze klant"
  >
    <table class="check__table">
      <thead>
        <tr>
          <th scope="col">
            Artikel
          </th>
          <th scope="col">
            Bruto
          </th>
          <th scope="col">
            Klantprijs
          </th>
          <th scope="col">
            Bron
          </th>
          <th scope="col">
            Marge
          </th>
        </tr>
      </thead>
      <tbody>
        <tr
          v-for="line in result.lines"
          :key="line.article_id"
        >
          <td>{{ line.code }} {{ line.name }}</td>
          <td>{{ formatCents(line.gross_cents) }}</td>
          <td :class="{ 'check__surcharge': line.surcharge }">
            {{ formatCents(line.price_cents) }}<template v-if="line.surcharge">
              (opslag)
            </template>
          </td>
          <td>{{ line.source_label }}</td>
          <td :class="{ 'check__below': line.below_cost }">
            {{ margin(line.margin_bp) }}<template v-if="line.below_cost">
              onder kostprijs
            </template>
          </td>
        </tr>
      </tbody>
    </table>
    <p v-if="result.missing.length > 0">
      Niet gevonden: {{ result.missing.join(', ') }}
    </p>
  </div>
</template>

<style scoped>
.check {
  display: flex;
  flex-wrap: wrap;
  align-items: end;
  gap: 8px;
}

.check > :first-child {
  flex: 1 1 16rem;
}

.check__result {
  overflow-x: auto;
  max-width: 100%;
  margin-top: 12px;
}

.check__table {
  width: 100%;
  border-collapse: collapse;
}

.check__table th,
.check__table td {
  padding: 6px;
  border-bottom: 1px solid var(--color-line-soft);
  text-align: left;
}

.check__surcharge {
  color: var(--color-warn-text);
}

.check__below {
  color: var(--color-danger);
}
</style>
