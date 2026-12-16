<template>
  <q-page class="cutzone-page">
    <div class="text-h6 text-weight-bold q-mb-md">رزروهای من</div>

    <q-inner-loading :showing="loading" />

    <q-banner v-if="error" rounded class="bg-red-1 text-negative q-mb-md">{{ error }}</q-banner>

    <div v-if="bookings.length" class="q-gutter-y-sm">
      <q-card v-for="item in bookings" :key="item.public_id" flat bordered>
        <q-card-section>
          <div class="row items-center justify-between">
            <div class="text-weight-bold">{{ item.salon.name }}</div>
            <q-badge :color="bookingStatus(item.status).color">{{ bookingStatus(item.status).label }}</q-badge>
          </div>
          <div class="q-mt-xs">{{ dateTimeLabel(item.starts_at) }}</div>
          <div class="text-caption text-grey-7">آرایشگر: {{ item.barber.name || '-' }}</div>
        </q-card-section>
        <q-card-actions v-if="canCancel(item)" align="left">
          <q-btn flat no-caps color="negative" label="لغو نوبت" @click="askCancel(item)" />
        </q-card-actions>
      </q-card>
    </div>

    <div v-else-if="!loading && !error" class="text-grey-7 text-center q-mt-xl">هنوز رزروی ندارید.</div>
  </q-page>
</template>

<script setup>
import { onMounted, ref } from 'vue'
import { useQuasar } from 'quasar'
import { api } from 'src/api/client'
import { bookingStatus, dateTimeLabel, money } from 'src/utils/format'

const $q = useQuasar()
const bookings = ref([])
const loading = ref(false)
const error = ref('')

async function load () {
  loading.value = true
  error.value = ''

  try {
    bookings.value = (await api.get('/bookings')).data
  } catch (e) {
    error.value = e.message
  } finally {
    loading.value = false
  }
}

function canCancel (item) {
  return item.status === 'confirmed' && new Date(item.starts_at) > new Date()
}

function askCancel (item) {
  const free = item.free_cancel_until && new Date(item.free_cancel_until) > new Date()

  $q.dialog({
    title: 'لغو نوبت',
    message: free
      ? 'لغو رایگان است و کمیسیون به کیف پول شما برمی‌گردد.'
      : `مهلت لغو رایگان تمام شده است. با لغو، کمیسیون (${money(item.commission_amount)}) برنمی‌گردد.`,
    ok: { label: 'لغو نوبت', color: 'negative', unelevated: true },
    cancel: { label: 'انصراف', flat: true }
  }).onOk(async () => {
    try {
      await api.post(`/bookings/${item.public_id}/cancel`)
      $q.notify({ type: 'positive', message: 'نوبت لغو شد.' })
      await load()
    } catch (e) {
      $q.notify({ type: 'negative', message: e.message })
    }
  })
}

onMounted(load)
</script>
