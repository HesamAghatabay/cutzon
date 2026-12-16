<template>
  <q-page class="cutzone-page">
    <q-inner-loading :showing="loading" />

    <q-banner v-if="error" rounded class="bg-red-1 text-negative q-mb-md">{{ error }}</q-banner>

    <template v-if="salon">
      <div class="row items-center q-mb-md">
        <q-btn flat round dense icon="arrow_forward" :to="{ name: 'salons' }" aria-label="بازگشت" />
        <div class="col">
          <div class="text-h6 text-weight-bold">{{ salon.name }}</div>
          <div class="text-caption text-grey-7">{{ salon.city?.name }}</div>
        </div>
      </div>

      <div v-if="!salon.barbers?.length" class="text-grey-7">هنوز آرایشگری برای این سالن ثبت نشده است.</div>

      <template v-else>
        <div class="text-subtitle2 q-mb-sm">آرایشگر</div>
        <div class="q-gutter-sm q-mb-md">
          <q-chip
            v-for="barber in salon.barbers"
            :key="barber.id"
            clickable
            :color="barber.id === barberId ? 'primary' : 'grey-3'"
            :text-color="barber.id === barberId ? 'white' : 'dark'"
            @click="barberId = barber.id"
          >
            {{ barber.name || 'آرایشگر' }}
          </q-chip>
        </div>

        <div class="text-subtitle2 q-mb-sm">روز</div>
        <div class="row no-wrap q-gutter-sm q-mb-md" style="overflow-x: auto; padding-bottom: 6px">
          <q-btn
            v-for="item in days"
            :key="item.iso"
            no-caps
            unelevated
            :color="item.iso === date ? 'primary' : 'grey-3'"
            :text-color="item.iso === date ? 'white' : 'dark'"
            style="min-width: 64px; flex: 0 0 auto"
            @click="date = item.iso"
          >
            <div class="column items-center">
              <span class="text-caption">{{ item.weekday }}</span>
              <span class="text-weight-bold">{{ item.day }}</span>
              <span class="text-caption">{{ item.month }}</span>
            </div>
          </q-btn>
        </div>

        <div class="text-subtitle2 q-mb-sm">ساعت‌های خالی</div>
        <q-linear-progress v-if="slotsLoading" indeterminate class="q-mb-sm" />

        <div v-if="slots.length" class="row q-col-gutter-sm">
          <div v-for="slot in slots" :key="slot.id" class="col-4">
            <q-btn outline color="primary" class="full-width" :label="timeOf(slot.starts_at)" @click="openConfirm(slot)" />
          </div>
        </div>
        <div v-else-if="!slotsLoading" class="text-grey-7">برای این روز ساعت خالی وجود ندارد.</div>
      </template>
    </template>

    <q-dialog v-model="confirmOpen">
      <q-card style="width: 360px; max-width: 92vw">
        <q-card-section>
          <div class="text-h6">تأیید رزرو</div>
        </q-card-section>
        <q-card-section v-if="selectedSlot" class="q-pt-none">
          <div class="q-mb-sm text-weight-bold">{{ dateTimeLabel(selectedSlot.starts_at) }}</div>
          <div class="q-mb-md">{{ salon?.name }}، {{ currentBarber?.name || 'آرایشگر' }}</div>

          <div v-if="settings" class="text-body2 q-gutter-y-xs">
            <div>• کمیسیون <b>{{ money(settings.commission) }}</b> از کیف پول شما کم می‌شود.</div>
            <div v-if="settings.no_show_penalty">• <b>{{ money(settings.no_show_penalty) }}</b> تا پایان نوبت بلوکه می‌شود. اگر نیایید به آرایشگر می‌رسد و اگر بیایید آزاد می‌شود.</div>
            <div v-if="currentBarber?.free_cancel_hours">• تا <b>{{ toFaDigits(currentBarber.free_cancel_hours) }} ساعت</b> قبل از نوبت می‌توانید رایگان لغو کنید.</div>
            <div>• هزینه‌ی خدمت را در سالن می‌پردازید.</div>
          </div>
        </q-card-section>
        <q-card-actions align="between">
          <q-btn flat label="انصراف" v-close-popup />
          <q-btn unelevated color="primary" label="رزرو" :loading="booking" @click="book" />
        </q-card-actions>
      </q-card>
    </q-dialog>
  </q-page>
</template>

<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useQuasar } from 'quasar'
import { api } from 'src/api/client'
import { useAuthStore } from 'src/stores/auth'
import { dateTimeLabel, money, nextDays, timeOf, toFaDigits } from 'src/utils/format'

const props = defineProps({ slug: { type: String, required: true } })

const route = useRoute()
const router = useRouter()
const $q = useQuasar()
const auth = useAuthStore()

const salon = ref(null)
const settings = ref(null)
const loading = ref(false)
const error = ref('')
const barberId = ref(null)
const days = nextDays(14)
const date = ref(days[0].iso)
const slots = ref([])
const slotsLoading = ref(false)
const confirmOpen = ref(false)
const selectedSlot = ref(null)
const booking = ref(false)

const currentBarber = computed(() => salon.value?.barbers?.find((barber) => barber.id === barberId.value))

async function loadSlots () {
  if (!barberId.value) return

  slotsLoading.value = true
  slots.value = []

  try {
    slots.value = (await api.get(`/salons/${props.slug}/barbers/${barberId.value}/slots`, { date: date.value })).data
  } catch (e) {
    $q.notify({ type: 'negative', message: e.message })
  } finally {
    slotsLoading.value = false
  }
}

function openConfirm (slot) {
  selectedSlot.value = slot
  confirmOpen.value = true
}

async function book () {
  if (!auth.isLoggedIn) {
    router.push({ name: 'login', query: { redirect: route.fullPath } })
    return
  }

  booking.value = true

  try {
    await api.post('/bookings', { slot_id: selectedSlot.value.id })
    confirmOpen.value = false
    $q.notify({ type: 'positive', message: 'رزرو شما ثبت شد.' })
    router.push({ name: 'bookings' })
  } catch (e) {
    confirmOpen.value = false

    if (e.data?.code === 'slot_unavailable') {
      $q.notify({ type: 'warning', message: 'این ساعت همین الان رزرو شد. ساعت دیگری انتخاب کنید.' })
      await loadSlots()
    } else if (e.data?.code === 'insufficient_funds') {
      $q.dialog({
        title: 'موجودی کافی نیست',
        message: settings.value
          ? `برای رزرو حداقل ${money(settings.value.required_balance)} در کیف پول لازم است.`
          : 'موجودی کیف پول شما برای این رزرو کافی نیست.',
        ok: { label: 'کیف پول', unelevated: true },
        cancel: { label: 'بستن', flat: true }
      }).onOk(() => router.push({ name: 'wallet' }))
    } else {
      $q.notify({ type: 'negative', message: e.message })
    }
  } finally {
    booking.value = false
  }
}

onMounted(async () => {
  loading.value = true

  try {
    salon.value = (await api.get(`/salons/${props.slug}`)).data
    barberId.value = salon.value.barbers?.[0]?.id ?? null
    settings.value = (await api.get('/settings')).data
  } catch (e) {
    error.value = e.status === 404 ? 'این سالن پیدا نشد.' : e.message
  } finally {
    loading.value = false
  }
})

watch([barberId, date], loadSlots)
</script>
