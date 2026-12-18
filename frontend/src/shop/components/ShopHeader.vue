<script setup lang="ts">
// The shop header: logo, search, customer service, VAT switch, admin, account and cart, with the menu below.
import ShopIcon from './ShopIcon.vue'
import ShopNav from './ShopNav.vue'
import VatSwitch from './VatSwitch.vue'
import { useShop } from '../context'
import { assetUrl, phoneLink } from '../format'

defineProps<{ query?: string }>()
const { layout, root } = useShop()
const home = root || './'
const phone = layout.site.contact.phone
const cartCount = layout.shop.cartCount
</script>

<template>
  <header class="shop-head">
    <div class="shop-bar">
      <a class="shop-brand" :href="home"><img :src="assetUrl(root, layout.version, 'aquatechshop-logo.png')" alt="Aquatechshop.nl" width="216" height="44"></a>
      <form class="shop-search" :action="`${root}zoeken/`" method="get" role="search">
        <input type="search" name="q" :value="query ?? ''" placeholder="Zoek op product of artikelnummer" aria-label="Zoeken" maxlength="80" autocomplete="off" :data-suggest="`${root}zoeken/suggesties/`">
        <button type="submit" aria-label="Zoeken"><ShopIcon name="search" /></button>
      </form>
      <a v-if="phone" class="shop-phone" :href="phoneLink(phone)" :aria-label="`Klantenservice ${phone}`"><ShopIcon name="phone" /><span><small>Klantenservice</small><strong>{{ phone }}</strong></span></a>
      <div class="shop-actions">
        <VatSwitch />
        <a v-if="layout.can.beheer" class="shop-action shop-admin" :href="`${root}app/`" title="Naar het beheer"><ShopIcon name="admin" /><span>Beheer</span></a>
        <a class="shop-action" :href="`${root}account/`" title="Inloggen of mijn account" aria-label="Account"><ShopIcon name="user" /><span>Account</span></a>
        <a v-if="layout.shop.ordering" class="shop-action cart" :href="`${root}winkelwagen/`" title="Naar je winkelwagen" :aria-label="`Winkelwagen, ${cartCount} ${cartCount === 1 ? 'artikel' : 'artikelen'}`"><ShopIcon name="cart" /><span>Winkelwagen</span><b>{{ cartCount }}</b></a>
        <span v-else class="shop-action cart" aria-disabled="true" title="De winkelwagen volgt binnenkort"><ShopIcon name="cart" /><span>Winkelwagen</span><b>0</b></span>
      </div>
    </div>
    <ShopNav />
  </header>
</template>
