<script setup lang="ts">
import UiButton from '@/components/ui/UiButton.vue'

import { emptyRow, type AgreementRow } from './agreement-rows'

/**
 * The table "Maatwerk voor deze klant": per line a category or article, discount %, surcharge % or net price, value,
 * project, valid until and note, with what the price group alone would give next to it.
 */

defineProps<{
  categories: readonly { value: string; label: string }[]
  errors: readonly (string | undefined)[]
}>()

const rows = defineModel<AgreementRow[]>({ required: true })

function add(): void {
  rows.value = [...rows.value, emptyRow()]
}

function remove(key: number): void {
  rows.value = rows.value.filter((row) => row.key !== key)
}
</script>

<template>
  <div
    class="lines"
    data-layout-scroll-x
    tabindex="0"
    role="region"
    aria-label="Maatwerk voor deze klant"
  >
    <table class="lines__table">
      <thead>
        <tr>
          <th scope="col">
            Geldt voor
          </th>
          <th scope="col">
            Soort
          </th>
          <th scope="col">
            Waarde
          </th>
          <th scope="col">
            Groep zou geven
          </th>
          <th scope="col">
            Project
          </th>
          <th scope="col">
            Geldig t/m
          </th>
          <th scope="col">
            Notitie
          </th>
          <th scope="col">
            <span class="visually-hidden">Verwijderen</span>
          </th>
        </tr>
      </thead>
      <tbody>
        <tr
          v-for="(row, index) in rows"
          :key="row.key"
          :class="{ 'lines__row--expired': row.expired }"
        >
          <td>
            <div class="lines__target">
              <select
                v-model="row.target"
                aria-label="Categorie of artikel"
                class="lines__input"
              >
                <option value="categorie">
                  Categorie
                </option>
                <option value="artikel">
                  Artikel
                </option>
              </select>
              <select
                v-if="row.target === 'categorie'"
                v-model="row.category_id"
                aria-label="Categorie"
                class="lines__input"
              >
                <option value="">
                  Kies…
                </option>
                <option
                  v-for="category in categories"
                  :key="category.value"
                  :value="category.value"
                >
                  {{ category.label }}
                </option>
              </select>
              <input
                v-else
                v-model="row.article_code"
                aria-label="Artikelcode"
                placeholder="Artikelcode"
                class="lines__input"
                autocomplete="off"
              >
            </div>
            <small v-if="row.target === 'artikel' && row.article_name">{{ row.article_name }}</small>
            <small
              v-if="errors[index]"
              class="lines__error"
            >{{ errors[index] }}</small>
          </td>
          <td>
            <select
              v-model="row.kind"
              aria-label="Soort"
              class="lines__input"
            >
              <option value="korting">
                Korting %
              </option>
              <option value="opslag">
                Opslag %
              </option>
              <option
                v-if="row.target === 'artikel'"
                value="netto"
              >
                Nettoprijs €
              </option>
            </select>
          </td>
          <td>
            <input
              v-model="row.value"
              aria-label="Waarde"
              inputmode="decimal"
              :class="['lines__input', 'lines__value', { 'lines__value--surcharge': row.kind === 'opslag' }]"
            >
          </td>
          <td class="lines__group">
            {{ row.group }}
          </td>
          <td>
            <input
              v-model="row.project"
              aria-label="Project"
              class="lines__input"
            >
          </td>
          <td>
            <input
              v-model="row.valid_until"
              type="date"
              aria-label="Geldig t/m"
              class="lines__input"
            >
            <small v-if="row.expired">Verlopen</small>
          </td>
          <td>
            <input
              v-model="row.note"
              aria-label="Notitie"
              class="lines__input"
            >
          </td>
          <td>
            <UiButton
              variant="ghost"
              :aria-label="`Afspraak ${String(index + 1)} verwijderen`"
              @click="remove(row.key)"
            >
              ✕
            </UiButton>
          </td>
        </tr>
      </tbody>
    </table>
    <p v-if="rows.length === 0">
      Nog geen maatwerk. De prijsgroep geldt.
    </p>
  </div>
  <div class="lines__actions">
    <UiButton @click="add">
      + Afspraak
    </UiButton>
  </div>
</template>

<style scoped>
.lines {
  overflow-x: auto;
  max-width: 100%;
}

.lines__table {
  width: 100%;
  border-collapse: collapse;
}

.lines__table th,
.lines__table td {
  padding: 6px;
  border-bottom: 1px solid var(--color-line-soft);
  text-align: left;
  vertical-align: top;
}

.lines__target {
  display: flex;
  gap: 6px;
}

.lines__input {
  min-height: 44px;
  padding: 4px 8px;
  border: 1px solid var(--color-border);
  border-radius: 6px;
  background: var(--color-surface);
  color: var(--color-text);
  font: inherit;
  max-width: 14rem;
}

.lines__value {
  width: 6rem;
}

.lines__value--surcharge {
  background: var(--color-warn-soft);
  border-color: var(--color-warning);
}

.lines__group {
  color: var(--color-text-muted);
  white-space: nowrap;
}

.lines__row--expired {
  color: var(--color-text-muted);
}

.lines__error {
  display: block;
  color: var(--color-danger);
}

.lines__actions {
  margin-top: 8px;
}

.visually-hidden {
  position: absolute;
  width: 1px;
  height: 1px;
  overflow: hidden;
  clip-path: inset(50%);
}
</style>
