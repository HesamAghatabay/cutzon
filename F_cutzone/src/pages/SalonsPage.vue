<template>
  <q-page class="cutzone-page">
    <div class="text-h6 text-weight-bold q-mb-md">سالن‌های آرایشگری</div>

    <q-select
      v-model="city"
      outlined
      dense
      clearable
      emit-value
      map-options
      label="شهر"
      class="q-mb-md"
      :options="cities"
      option-value="slug"
      option-label="name"
    />

    <q-inner-loading :showing="loading" />

    <q-banner v-if="error" rounded class="bg-red-1 text-negative q-mb-md">{{ error }}</q-banner>

    <q-list v-if="salons.length" class="q-gutter-y-sm">
      <q-card v-for="salon in salons" :key="salon.public_id" flat bordered>
        <q-item clickable :to="{ name: 'salon', params: { slug: salon.slug } }">
          <q-item-section avatar>
            <q-avatar color="primary" text-color="white" icon="content_cut" />
          </q-item-section>
          <q-item-section>
            <q-item-label class="text-weight-bold">{{ salon.name }}</q-item-label>
            <q-item-label caption>{{ salon.city?.name }}</q-item-label>
          </q-item-section>
          <q-item-section side>
            <q-icon name="chevron_left" />
          </q-item-section>
        </q-item>
      </q-card>
    </q-list>

    <div v-else-if="!loading && !error" class="text-grey-7 text-center q-mt-xl">سالنی پیدا نشد.</div>
  </q-page>
</template>

<script setup>
import { onMounted, ref, watch } from 'vue'
import { api } from 'src/api/client'

const cities = ref([])
const city = ref(null)
const salons = ref([])
const loading = ref(false)
const error = ref('')

async function loadSalons () {
  loading.value = true
  error.value = ''

  try {
    salons.value = (await api.get('/salons', { city: city.value })).data
  } catch (e) {
    error.value = e.message
  } finally {
    loading.value = false
  }
}

onMounted(async () => {
  try {
    cities.value = (await api.get('/cities')).data
  } catch (e) {
    error.value = e.message
  }

  await loadSalons()
})

watch(city, loadSalons)
</script>
