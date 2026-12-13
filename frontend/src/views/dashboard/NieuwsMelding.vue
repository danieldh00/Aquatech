<script setup lang="ts">
import { computed } from 'vue'
import { RouterLink } from 'vue-router'

import NavIcon from '@/components/NavIcon.vue'
import { session } from '@/session'

import './dashboard.css'

/** Banner on the start screen: news since the previous visit (the unread count of /api/me). */
const count = computed(() => session.user?.news_unread ?? 0)
const text = computed(() => (count.value === 1 ? 'Eén nieuw bericht of nieuwe functie' : `${count.value > 9 ? 'Meer dan 9' : String(count.value)} nieuwe berichten en functies`))
</script>

<template>
  <section
    v-if="count > 0"
    class="news-banner"
    role="status"
  >
    <span class="news-banner-ico"><NavIcon name="news" /></span>
    <span class="news-banner-text"><strong>Er is nieuws sinds je vorige bezoek.</strong> {{ text }} op de pagina Nieuws.</span>
    <RouterLink
      class="btn primary"
      :to="{ name: 'news' }"
    >Bekijken</RouterLink>
  </section>
</template>
