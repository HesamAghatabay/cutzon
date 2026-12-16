<template>
  <q-layout view="hHh lpR fFf" class="cutzone-layout">
    <q-header elevated class="bg-dark text-white">
      <q-toolbar>
        <q-toolbar-title class="text-weight-bold">کات‌زون</q-toolbar-title>
        <q-btn v-if="auth.isLoggedIn" flat dense round icon="logout" aria-label="خروج" @click="onLogout" />
        <q-btn v-else flat dense label="ورود" :to="{ name: 'login' }" />
      </q-toolbar>
    </q-header>

    <q-page-container>
      <router-view />
    </q-page-container>

    <q-footer elevated class="bg-white text-grey-8">
      <q-tabs dense no-caps active-color="primary" indicator-color="primary" align="justify">
        <q-route-tab :to="{ name: 'salons' }" exact icon="storefront" label="سالن‌ها" />
        <q-route-tab :to="{ name: 'bookings' }" icon="event" label="رزروها" />
        <q-route-tab :to="{ name: 'wallet' }" icon="account_balance_wallet" label="کیف پول" />
      </q-tabs>
    </q-footer>
  </q-layout>
</template>

<script setup>
import '@fontsource/vazirmatn/400.css'
import '@fontsource/vazirmatn/700.css'
import { onBeforeUnmount, onMounted } from 'vue'
import { useRouter } from 'vue-router'
import { useQuasar } from 'quasar'
import { useAuthStore } from 'src/stores/auth'

const auth = useAuthStore()
const router = useRouter()
const $q = useQuasar()

function onUnauthorized () {
  auth.clear()
  $q.notify({ type: 'warning', message: 'نشست شما تمام شده است. دوباره وارد شوید.' })
  router.push({ name: 'login' })
}

async function onLogout () {
  await auth.logout()
  router.push({ name: 'salons' })
}

onMounted(() => window.addEventListener('cutzone:unauthorized', onUnauthorized))
onBeforeUnmount(() => window.removeEventListener('cutzone:unauthorized', onUnauthorized))
</script>

<style>
body,
.q-field__native,
.q-btn,
.q-tab__label {
  font-family: 'Vazirmatn', Tahoma, sans-serif;
}

.cutzone-page {
  max-width: 520px;
  margin: 0 auto;
  padding: 16px 16px 80px;
}
</style>
