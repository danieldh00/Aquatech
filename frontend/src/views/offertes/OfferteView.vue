<script setup lang="ts">
import { defineAsyncComponent, provide } from 'vue'
import QuoteOrderCard from '@/components/quotes/QuoteOrderCard.vue'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiPill from '@/components/ui/UiPill.vue'
import UiTextarea from '@/components/ui/UiTextarea.vue'
import UnsavedChangesDialog from '@/components/ui/UnsavedChangesDialog.vue'
import { RouterLink } from 'vue-router'
import { quoteDate, quoteMoment, statusTone } from '@/api/quotes'
import { formatCents } from '@/utils/money'
import QuoteCustomerCard from './QuoteCustomerCard.vue'
import QuoteDetailsCard from './QuoteDetailsCard.vue'
import QuoteTemplateCard from './QuoteTemplateCard.vue'
import QuoteLinesCard from './QuoteLinesCard.vue'
import QuoteKindSwitch from './QuoteKindSwitch.vue'
import QuoteTermsWarning from './QuoteTermsWarning.vue'
import QuoteDialogs from './QuoteDialogs.vue'
import { useQuoteEditor, QUOTE_EDITOR } from './useQuoteEditor'
import { can } from '@/session'
import UiEditArea from '@/components/ui/UiEditArea.vue'
import './quotes.css'

/** Blocks that load on their own; the Installatie ones only for such a quote. */
const QuoteHoursCard = defineAsyncComponent(() => import('./QuoteHoursCard.vue'))
const QuoteUnplacedCard = defineAsyncComponent(() => import('./QuoteUnplacedCard.vue'))
const QuoteTravelCard = defineAsyncComponent(() => import('./QuoteTravelCard.vue'))
const QuoteCrewCard = defineAsyncComponent(() => import('./QuoteCrewCard.vue'))
const QuotePaymentCard = defineAsyncComponent(() => import('./QuotePaymentCard.vue'))
const QuoteCustomerView = defineAsyncComponent(() => import('./QuoteCustomerView.vue'))

/** The document chain loads on its own, so its chunk stays out of the main bundle's preload map. */
const DocumentChain = defineAsyncComponent(() => import('@/components/sales/DocumentChain.vue'))

/** One quote (ADR 0070); the state lives in useQuoteEditor, the big blocks are their own components. */
const editor = useQuoteEditor()
provide(QUOTE_EDITOR, editor)
const { STATUS_NAMES, acting, archive, askStatus, canInvoice, changedElsewhere, chooseStatus, copy, copyLink, deleteOpen, excel, form, formatBp, guard, invoice, isNew, loadError, loading, locked, makeLink, margin, marginOn, notice, openMail, pdf, priceChanges, quote, reload, requestFacts, revokeLink, saveState, saving, setFollowUpOff, statusActions, title, totals, updatePrices } = editor
const { customerView, isInstallation, result: installationResult } = editor.installation
</script>

<template>
  <UiPageHeader :title="title">
    <template #actions>
      <label
        v-if="quote"
        class="qt-status-select"
      >
        Status
        <select
          :value="quote.status"
          :disabled="acting.busy.value || statusActions.length === 0 || !can('offertes.bewerken')"
          @change="chooseStatus(($event.target as HTMLSelectElement))"
        >
          <option :value="quote.status">{{ quote.status === 'verzonden' && quote.expired ? 'Verlopen' : quote.status_label }}</option>
          <option
            v-for="action in statusActions"
            :key="action.target"
            :value="action.target"
          >{{ STATUS_NAMES[action.target] }}</option>
        </select>
      </label>
      <span
        v-if="saveState"
        class="qt-saved"
        role="status"
      >{{ saveState }}</span>
      <UiButton
        v-if="quote && can('gegevens.projectbedragen+gegevens.klantcontact')"
        :busy="acting.busy.value"
        @click="pdf"
      >
        PDF / afdrukken
      </UiButton>
      <UiButton
        v-if="quote"
        :busy="acting.busy.value"
        @click="excel"
      >
        Exporteer naar Excel
      </UiButton>
      <details
        v-if="quote && can('offertes.bewerken')"
        class="qt-menu"
      >
        <summary
          aria-label="Meer acties"
        >
          ⋯
        </summary>
        <div class="qt-menu__list">
          <button
            v-if="can('offertes.versturen')"
            type="button"
            @click="openMail"
          >
            Versturen per e-mail
          </button>
          <button
            v-if="can('offertes.bewerken')"
            type="button"
            @click="copy"
          >
            Kopie maken
          </button>
          <button
            v-if="can('offertes.bewerken')"
            type="button"
            @click="archive(quote.archived_at === null)"
          >
            {{ quote.archived_at === null ? 'Archiveren' : 'Uit archief halen' }}
          </button>
          <button
            v-if="can('offertes.volledig')"
            type="button"
            class="qt-menu__danger"
            @click="deleteOpen = true"
          >
            Verwijderen
          </button>
        </div>
      </details>
    </template>
  </UiPageHeader>

  <DocumentChain
    v-if="quote && !isNew"
    :id="quote.id"
    kind="quote"
  />

  <div class="qt-stack">
    <UiAlert
      v-if="loadError"
      tone="error"
    >
      De offerte kon niet worden geladen: {{ loadError }}
    </UiAlert>
    <UiAlert
      v-if="saving.error.value"
      tone="error"
    >
      {{ saving.error.value }}
      <UiButton
        v-if="changedElsewhere"
        @click="reload"
      >
        Opnieuw laden
      </UiButton>
    </UiAlert>
    <UiAlert
      v-if="acting.error.value"
      tone="error"
    >
      {{ acting.error.value }}
    </UiAlert>
    <UiAlert
      v-if="notice"
      tone="success"
    >
      {{ notice }}
    </UiAlert>
    <UiAlert
      v-if="quote?.locked"
      tone="info"
    >
      Deze offerte is akkoord en ligt vast. Je kunt hem niet meer wijzigen.
    </UiAlert>
    <UiAlert
      v-if="quote?.renewal_requested_at"
      tone="warning"
    >
      <div class="qt-notice">
        <span>De klant vraagt een nieuwe offerte (gevraagd op {{ quoteMoment(quote.renewal_requested_at) }}). Maak een nieuwe met dezelfde inhoud, of zet “Geldig t/m” verder als deze nog klopt.</span>
        <UiButton
          v-if="can('offertes.bewerken')"
          :busy="acting.busy.value"
          @click="copy"
        >
          Nieuwe offerte maken
        </UiButton>
      </div>
    </UiAlert>
    <UiAlert
      v-if="quote?.status === 'verzonden' && quote.share.active && !quote.archived_at && can('offertes.bewerken')"
      tone="info"
    >
      <div class="qt-notice">
        <span>De klant ziet wijzigingen meteen. Zet de offerte terug naar concept om rustig aan te passen; de klant kan hem dan niet openen tot je hem opnieuw verstuurt.</span>
        <UiButton
          :busy="acting.busy.value"
          @click="askStatus('concept')"
        >
          Terug naar concept
        </UiButton>
      </div>
    </UiAlert>
    <UiAlert
      v-if="priceChanges"
      tone="info"
    >
      <div class="qt-notice">
        <span>{{ priceChanges.changed }} {{ priceChanges.changed === 1 ? 'artikelprijs is' : 'artikelprijzen zijn' }} gewijzigd<template v-if="!Number.isNaN(priceChanges.difference_cents) && priceChanges.difference_cents !== 0"> ({{ priceChanges.difference_cents > 0 ? '+' : '' }}{{ formatCents(priceChanges.difference_cents) }} excl. btw)</template>.</span>
        <UiButton
          :busy="acting.busy.value"
          @click="updatePrices"
        >
          Prijzen bijwerken
        </UiButton>
      </div>
    </UiAlert>

    <UiAlert
      v-if="quote?.source === 'webshop' && quote.status === 'concept'"
      tone="info"
    >
      <strong>Webshop-aanvraag, te beoordelen.</strong>
      Controleer de prijzen en de marge, zet “Geldig t/m” en verstuur de offerte, of wijs hem af met een reden.
      <span
        v-for="line in requestFacts"
        :key="line"
        class="qt-sub"
      ><br>{{ line }}</span>
    </UiAlert>

    <p
      v-if="loading"
      class="qt-sub"
    >
      Offerte laden…
    </p>

    <template v-else-if="!loadError">
      <UiCard
        v-if="quote && can('offertes.versturen')"
        title="Digitale offerte"
      >
        <p class="qt-sub">
          Maak een link waarmee de klant de offerte online bekijkt, eventuele opties kiest en digitaal akkoord geeft met naam, handtekening en akkoord op de voorwaarden.
        </p>
        <UiAlert
          v-if="installationResult && isInstallation && installationResult.unplaced.count > 0"
          tone="warning"
        >
          {{ installationResult.unplaced.count }} {{ installationResult.unplaced.count === 1 ? 'regel' : 'regels' }} ({{ formatCents(installationResult.unplaced.amount_cents) }}) in "Nog in te delen" {{ installationResult.unplaced.count === 1 ? 'gaat' : 'gaan' }} niet mee naar de klant.
        </UiAlert>
        <QuoteTermsWarning />
        <div class="qt-actions">
          <UiButton
            variant="primary"
            :busy="acting.busy.value"
            @click="openMail"
          >
            Versturen per e-mail
          </UiButton>
          <UiButton
            v-if="!(quote.share.active && quote.share.url)"
            :busy="acting.busy.value"
            @click="makeLink"
          >
            Link maken
          </UiButton>
        </div>
        <template v-if="quote.share.active && quote.share.url">
          <div class="qt-link">
            <code>{{ quote.share.url }}</code>
            <UiButton @click="copyLink">
              Kopiëren
            </UiButton>
            <UiButton
              variant="danger"
              :busy="acting.busy.value"
              @click="revokeLink"
            >
              Link intrekken
            </UiButton>
          </div>
          <p class="qt-sub">
            Bekeken: {{ quote.share.view_count }}×
            <template v-if="quote.share.last_viewed_at">
              · laatst {{ quoteMoment(quote.share.last_viewed_at) }}
            </template>
          </p>
        </template>
        <template v-if="quote.follow_up && quote.status !== 'akkoord' && quote.status !== 'afgewezen'">
          <p
            v-if="quote.follow_up.last_at || quote.follow_up.next_on"
            class="qt-sub"
          >
            <template v-if="quote.follow_up.last_at">
              Laatste herinnering: {{ quoteMoment(quote.follow_up.last_at) }}.
            </template>
            <template v-if="quote.follow_up.next_on">
              Volgende herinnering: {{ quoteDate(quote.follow_up.next_on) }}.
            </template>
          </p>
          <label class="qt-check">
            <input
              type="checkbox"
              :checked="quote.follow_up.off"
              :disabled="acting.busy.value || !can('offertes.bewerken')"
              @change="setFollowUpOff(($event.target as HTMLInputElement).checked)"
            >
            Geen herinnering voor deze offerte
          </label>
        </template>
      </UiCard>

      <UiCard
        v-if="quote && (quote.archived_at || quote.sent_at || quote.sent_to || quote.send_error)"
        title="Status"
      >
        <p>
          <UiPill :tone="statusTone(quote)">
            {{ quote.status === 'verzonden' && quote.expired ? 'Verlopen' : quote.status_label }}
          </UiPill>
          <span
            v-if="quote.archived_at"
            class="qt-sub"
          >Gearchiveerd op {{ quoteDate(quote.archived_at) }}</span>
        </p>
        <p
          v-if="quote.sent_to"
          class="qt-sub"
        >
          Verstuurd naar {{ quote.sent_to }}
        </p>
        <UiAlert
          v-if="quote.send_error"
          tone="error"
        >
          Versturen mislukt: {{ quote.send_error }}
        </UiAlert>
      </UiCard>

      <UiEditArea right="offertes.bewerken" note>
        <fieldset
          class="qt-fieldset"
          :disabled="locked"
        >
          <QuoteKindSwitch />

          <div class="qt-two">
          <QuoteCustomerCard />

          <QuoteDetailsCard />
          </div>

          <QuoteTemplateCard />

          <UiCard title="Inleiding">
          <UiField
            v-slot="{ id, describedBy }"
            label="Inleiding"
          >
            <UiTextarea
              :id="id"
              v-model="form.intro"
              :described-by="describedBy"
              :rows="3"
            />
          </UiField>
          </UiCard>

          <QuoteCustomerView v-if="isInstallation && customerView" />
          <template v-else>
            <template v-if="isInstallation">
              <QuoteHoursCard />
              <QuoteUnplacedCard />
            </template>
            <QuoteLinesCard />
            <template v-if="isInstallation">
              <QuoteTravelCard />
              <QuoteCrewCard />
            </template>
          </template>

        </fieldset>
      </UiEditArea>

      <UiCard
        v-if="totals"
        title="Totaal"
      >
        <dl class="qt-totals">
          <template
            v-for="row in totals.sections"
            :key="row.section"
          >
            <dt>{{ row.label }}</dt>
            <dd>{{ formatCents(row.amount_cents) }}</dd>
          </template>
          <template v-if="totals.discount_total_cents !== 0">
            <dt>Subtotaal</dt>
            <dd>{{ formatCents(totals.subtotal_cents) }}</dd>
            <dt>Korting</dt>
            <dd>− {{ formatCents(totals.discount_total_cents) }}</dd>
          </template>
          <dt>Totaal excl. btw</dt>
          <dd>{{ formatCents(totals.excl_cents) }}</dd>
          <template
            v-for="row in totals.vat"
            :key="row.rate"
          >
            <dt>Btw {{ row.rate }}% over {{ formatCents(row.excl_cents) }}</dt>
            <dd>{{ formatCents(row.vat_cents) }}</dd>
          </template>
          <dt class="qt-strong">
            Totaal
          </dt>
          <dd class="qt-strong">
            {{ formatCents(totals.total_cents) }}
          </dd>
          <template v-if="totals.deposit_amount_cents > 0">
            <dt>Aanbetaling (incl. btw)</dt>
            <dd>{{ formatCents(totals.deposit_amount_cents) }}</dd>
          </template>
        </dl>
      </UiCard>

      <UiCard
        v-if="marginOn && margin"
        title="Marge"
      >
        <UiPill tone="neutral">
          Alleen intern
        </UiPill>
        <div class="qt-margin-cards">
          <div>
            <span>Opbrengst excl. btw</span>
            <b>{{ formatCents(margin.revenue_cents) }}</b>
          </div>
          <div>
            <span>Kosten</span>
            <b>{{ formatCents(margin.cost_cents) }}</b>
          </div>
          <div>
            <span>Marge</span>
            <b :class="{ 'qt-low': margin.low }">{{ formatCents(margin.margin_cents) }}<template v-if="margin.margin_bp !== null"> · {{ formatBp(margin.margin_bp) }}</template></b>
          </div>
        </div>
        <UiAlert
          v-if="margin.low"
          tone="warning"
        >
          De marge ligt onder het minimum van {{ formatBp(margin.min_margin_bp) }}.
        </UiAlert>
        <p
          v-if="margin.unknown.length > 0"
          class="qt-margin-warn"
        >
          Geen kostprijs bekend voor {{ margin.unknown.join(', ') }}: die regels tellen niet mee.
        </p>
      </UiCard>

      <QuotePaymentCard v-if="quote" />

      <fieldset
        class="qt-fieldset"
        :disabled="locked"
      >
        <UiEditArea right="offertes.bewerken">
          <UiCard title="Voorwaarden">
          <UiField
            v-slot="{ id, describedBy }"
            label="Voorwaarden"
          >
            <UiTextarea
              :id="id"
              v-model="form.terms"
              :described-by="describedBy"
              :rows="3"
            />
          </UiField>
          </UiCard>

          <UiCard title="Interne notitie">
            <UiField
              v-slot="{ id, describedBy }"
              label="Interne notitie"
              hint="Nooit zichtbaar voor de klant."
            >
              <UiTextarea
                :id="id"
                v-model="form.internal_note"
                :described-by="describedBy"
                :rows="3"
              />
            </UiField>
          </UiCard>
        </UiEditArea>
      </fieldset>

      <UiCard
        v-if="quote?.acceptance"
        title="Akkoord"
      >
        <p class="qt-strong">
          {{ quote.acceptance.answer === 'akkoord' ? 'Akkoord' : 'Afgewezen' }} door {{ quote.acceptance.name }}
        </p>
        <p class="qt-sub">
          {{ quoteMoment(quote.acceptance.at) }} · via {{ quote.acceptance.via }} · totaal {{ formatCents(quote.acceptance.total_cents) }}
        </p>
        <p
          v-if="quote.acceptance.reason"
          class="qt-pre"
        >
          Reden: {{ quote.acceptance.reason }}
        </p>
        <img
          v-if="quote.acceptance.signature"
          class="qt-image"
          :src="quote.acceptance.signature"
          alt="Handtekening van de klant"
        >
      </UiCard>

      <UiCard
        v-if="quote && (quote.invoices.length > 0 || (canInvoice && (quote.can_invoice || quote.can_deposit_invoice)))"
        title="Facturen"
      >
        <p
          v-for="made in quote.invoices"
          :key="made.id"
        >
          <RouterLink :to="{ name: 'invoice', params: { id: made.id } }">
            {{ made.instalment ? 'Termijnfactuur' : made.deposit ? 'Aanbetalingsfactuur' : 'Factuur' }} {{ made.number ?? '(concept)' }}
          </RouterLink>
          <span class="qt-sub">{{ made.status }} · {{ formatCents(made.total_cents) }}</span>
        </p>
        <div
          v-if="canInvoice"
          class="qt-actions"
        >
          <UiButton
            v-if="quote.can_invoice"
            variant="primary"
            :busy="acting.busy.value"
            @click="invoice(false)"
          >
            Factuur maken
          </UiButton>
          <UiButton
            v-if="quote.can_deposit_invoice"
            :busy="acting.busy.value"
            @click="invoice(true)"
          >
            Aanbetalingsfactuur maken
          </UiButton>
        </div>
      </UiCard>
      <QuoteOrderCard
        v-if="quote"
        :quote-id="quote.id"
        :accepted="quote.status === 'akkoord'"
      />
    </template>
  </div>

  <QuoteDialogs />

  <UnsavedChangesDialog
    :labels="guard.asking.value"
    @stay="guard.stay"
    @leave="guard.leave"
  />
</template>
