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
      { path: '/klanten/:id', name: 'customer', component: empty },
      { path: '/debiteuren', name: 'debtors', component: empty },
    ],
  })
  await router.push(path)
  await router.isReady()
  return router
}
