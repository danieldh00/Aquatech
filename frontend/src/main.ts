import { createApp } from 'vue'

import App from './App.vue'
import router from './router'
import './assets/main.css'
import { reloadOnStaleChunk } from './utils/stale-chunk'

reloadOnStaleChunk(window, router)
createApp(App).use(router).mount('#app')
