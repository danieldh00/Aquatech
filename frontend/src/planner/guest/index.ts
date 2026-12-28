import { createApp } from 'vue'

import GuestPlanner from './GuestPlanner.vue'
import './guest.css'

/** Shows the steps for a visitor on a phone in front of the drawing screen. */
export function mountGuestPlanner(): void {
  const host = document.createElement('main')
  host.className = 'guest-planner'
  document.querySelector('.layout')?.before(host)
  document.body.classList.add('guest')
  createApp(GuestPlanner).mount(host)
}
