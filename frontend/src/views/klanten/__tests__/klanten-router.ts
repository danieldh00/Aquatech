import { createMemoryHistory, createRouter, type Router } from 'vue-router'

/** A router with only the Klanten routes, so RouterLink and useRoute work in a mounted view. */
export async function klantenRouter(path: string): Promise<Router> {
  const empty = { render: () => null }
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/', name: 'home', component: empty },
      { path: '/klanten', name: 'customers', component: empty },
      { path: '/klanten/importeren', name: 'customer-import', component: empty },
      { path: '/klanten/aanmeldingen', name: 'customer-sign-ups', component: empty },
      { path: '/klanten/:id', name: 'customer', component: empty },
      { path: '/debiteuren', name: 'debtors', component: empty },
      { path: '/facturen', name: 'invoices', component: empty },
      { path: '/facturen/instellingen', name: 'invoice-settings', component: empty },
      { path: '/koppelingen/visma', name: 'visma', component: empty },
    ],
  })
  await router.push(path)
  await router.isReady()
  return router
}
