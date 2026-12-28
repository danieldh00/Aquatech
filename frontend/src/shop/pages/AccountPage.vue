<script setup lang="ts">
// An account page of the shop (ADR 0154, Melding: TAK-0168): log in, register, forgotten and new password, confirm
// e-mail address, Mijn account, Mijn bestellingen, project lists, quotes and the quote request form (TAK-0176). Draws the view model of the old
// storefront 1-op-1; access and redirects stay with the old storefront. Mijn profiel and its e-mail
// confirmation (TAK-0172) are the exception: Laravel fills their page part and handles their forms.
import AccountEmailChange from '../components/account/AccountEmailChange.vue'
import AccountSeasonUnsubscribe from '../components/account/AccountSeasonUnsubscribe.vue'
import AccountHome from '../components/account/AccountHome.vue'
import AccountLists from '../components/account/AccountLists.vue'
import AccountOrders from '../components/account/AccountOrders.vue'
import AccountProfile from '../components/account/AccountProfile.vue'
import AccountQuotes from '../components/account/AccountQuotes.vue'
import AccountQuoteForm from '../components/account/AccountQuoteForm.vue'
import AccountFormAnswer from '../components/account/AccountFormAnswer.vue'
import AuthForm from '../components/account/AuthForm.vue'
import PlannerSignup from '../components/account/PlannerSignup.vue'
import ShopLayout from '../components/ShopLayout.vue'
import type { AccountPageModel } from '../model'
import { provideShop } from '../context'

const props = defineProps<{
  model: AccountPageModel
  /** Extra relative path when the page is served one or more folders deeper than its real address (the /test/ page). */
  rootPrefix?: string
}>()
const model = props.model
const page = model.page
provideShop({ layout: model.layout, root: `${props.rootPrefix ?? ''}${model.root}` })
</script>

<template>
  <ShopLayout>
    <AccountHome v-if="page.kind === 'account'" :page="page" />
    <AccountOrders v-else-if="page.kind === 'orders'" :page="page" />
    <AccountLists v-else-if="page.kind === 'project-lists' || page.kind === 'project-list'" :page="page" />
    <AccountProfile v-else-if="page.kind === 'profile'" :page="page" />
    <AccountEmailChange v-else-if="page.kind === 'email-change'" :page="page" />
    <AccountSeasonUnsubscribe v-else-if="page.kind === 'season-unsubscribe'" :page="page" />
    <AccountQuotes v-else-if="page.kind === 'quotes' || page.kind === 'quote'" :page="page" />
    <AccountQuoteForm v-else-if="page.kind === 'quote-form'" :page="page" />
    <AccountFormAnswer v-else-if="page.kind === 'not-found' || page.kind === 'no-order-access' || page.kind === 'check-mail'" :page="page" />
    <PlannerSignup v-else-if="page.kind === 'planner'" :page="page" />
    <AuthForm v-else :page="page" />
  </ShopLayout>
</template>
