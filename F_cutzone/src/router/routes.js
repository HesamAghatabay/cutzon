import { useAuthStore } from 'src/stores/auth'

const requireAuth = (to) => {
  return useAuthStore().isLoggedIn ? true : { name: 'login', query: { redirect: to.fullPath } }
}

const guestOnly = () => {
  return useAuthStore().isLoggedIn ? { name: 'salons' } : true
}

const routes = [
  {
    path: '/login',
    name: 'login',
    component: () => import('pages/LoginPage.vue'),
    beforeEnter: guestOnly
  },
  {
    path: '/',
    component: () => import('layouts/CustomerLayout.vue'),
    children: [
      { path: '', name: 'salons', component: () => import('pages/SalonsPage.vue') },
      { path: 'salons/:slug', name: 'salon', component: () => import('pages/SalonPage.vue'), props: true },
      { path: 'bookings', name: 'bookings', component: () => import('pages/BookingsPage.vue'), beforeEnter: requireAuth },
      { path: 'wallet', name: 'wallet', component: () => import('pages/WalletPage.vue'), beforeEnter: requireAuth }
    ]
  },
  {
    path: '/:catchAll(.*)*',
    component: () => import('pages/ErrorNotFound.vue')
  }
]

export default routes
