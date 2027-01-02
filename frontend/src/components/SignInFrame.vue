<script setup lang="ts">
import logo from '/logo-white.png'

/**
 * Full-screen frame of the screens around signing in, without the bar of the app (Melding: TAK-0667): the photo with the
 * logo is a band above the form, and half of a wide screen. The slot holds the form (or the message).
 */
</script>

<template>
  <div class="sign-in">
    <div class="photo">
      <img
        :src="logo"
        alt="AquaTech Service"
        width="321"
        height="66"
      >
    </div>
    <div class="panel">
      <slot />
    </div>
  </div>
</template>

<style scoped>
/* On top of the static bar of index.html (app-shell.css), so nothing moves while the app loads. */
.sign-in {
  position: absolute;
  z-index: 31;
  top: 0;
  right: 0;
  left: 0;
  display: grid;
  grid-template-rows: auto 1fr;
  grid-template-columns: minmax(0, 1fr);
  min-height: 100vh;
  min-height: 100dvh;
  background: var(--color-surface);
}

.photo {
  position: relative;
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 44px 24px;
}

/* Runs on under the round corners of the panel. */
.photo::before {
  position: absolute;
  inset: 0 0 -24px;
  background:
    linear-gradient(color-mix(in srgb, var(--at-navy) 72%, transparent), color-mix(in srgb, var(--at-navy) 50%, transparent)),
    url('../assets/sign-in.webp') center / cover var(--at-navy);
  content: '';
}

.photo img {
  position: relative;
  width: min(250px, 80%);
  height: auto;
}

.panel {
  position: relative;
  padding: 32px 24px 40px;
  border-radius: 24px 24px 0 0;
  background: var(--color-surface);
}

.panel > :slotted(*) {
  display: flex;
  flex-direction: column;
  gap: 16px;
  width: 100%;
  max-width: 380px;
  margin: 0 auto;
}

/* Larger than in the app: easy to hit, and from 16px an iPhone does not zoom in on a field. */
.panel :deep(:is(.input, .ui-input, .btn, .ui-button)) {
  min-height: 48px;
  border-radius: var(--radius-sm);
  font-size: 16px;
}

.panel :deep(:is(.btn, .ui-button)) {
  font-weight: 600;
  width: 100%;
}

@media (width >= 900px) {
  .sign-in {
    grid-template-rows: none;
    grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
  }

  .photo {
    padding: 48px;
  }

  .photo::before {
    inset: 0;
  }

  .photo img {
    width: min(320px, 80%);
  }

  .panel {
    display: grid;
    align-items: center;
    padding: 48px;
    border-radius: 0;
  }
}
</style>
