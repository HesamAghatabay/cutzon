<template>
  <q-page class="cutzone-page">
    <div class="text-h6 text-weight-bold q-mb-md">کیف پول</div>

    <q-inner-loading :showing="loading" />

    <q-banner v-if="error" rounded class="bg-red-1 text-negative q-mb-md">{{ error }}</q-banner>

    <template v-if="wallet">
      <q-card flat bordered class="q-mb-md">
        <q-card-section>
          <div class="text-caption text-grey-7">قابل استفاده</div>
          <div class="text-h5 text-weight-bold text-primary">{{ money(wallet.available) }}</div>
        </q-card-section>
        <q-separator />
        <q-card-section class="row">
          <div class="col">
            <div class="text-caption text-grey-7">موجودی کل</div>
            <div class="text-weight-bold">{{ money(wallet.balance) }}</div>
          </div>
          <div class="col">
            <div class="text-caption text-grey-7">بلوکه‌شده برای نوبت‌ها</div>
            <div class="text-weight-bold">{{ money(wallet.held) }}</div>
          </div>
        </q-card-section>
      </q-card>

      <q-banner v-if="settings" rounded class="bg-blue-1 text-grey-9 q-mb-md">
        برای رزرو هر نوبت حداقل {{ money(settings.required_balance) }} موجودی لازم است.
        کمیسیون هر رزرو {{ money(settings.commission) }} است.
      </q-banner>

      <q-banner rounded class="bg-grey-2 text-grey-8">
        شارژ آنلاین کیف پول به‌زودی فعال می‌شود. تا آن زمان شارژ از طریق پشتیبانی کات‌زون انجام می‌شود.
      </q-banner>
    </template>
  </q-page>
</template>

<script setup>
import { onMounted, ref } from 'vue'
import { api } from 'src/api/client'
import { money } from 'src/utils/format'

const wallet = ref(null)
const settings = ref(null)
const loading = ref(false)
const error = ref('')

onMounted(async () => {
  loading.value = true

  try {
    wallet.value = (await api.get('/wallet')).data
    settings.value = (await api.get('/settings')).data
  } catch (e) {
    error.value = e.message
  } finally {
    loading.value = false
  }
})
</script>
