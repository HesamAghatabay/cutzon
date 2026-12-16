<template>
  <q-page class="flex flex-center">
    <div class="cutzone-page" style="width: 100%">
      <div class="text-h5 text-weight-bold text-center q-mb-xs">کات‌زون</div>
      <div class="text-grey-7 text-center q-mb-lg">رزرو آنلاین آرایشگاه مردانه</div>

      <q-card flat bordered>
        <q-card-section>
          <div class="text-subtitle1 text-weight-bold q-mb-md">
            {{ mode === 'login' ? 'ورود به حساب' : 'ساخت حساب جدید' }}
          </div>

          <q-form class="q-gutter-md" @submit.prevent="submit">
            <q-input
              v-model="phone"
              outlined
              label="شماره موبایل"
              inputmode="tel"
              input-style="direction: ltr; text-align: right"
              :rules="[(v) => !!v || 'شماره موبایل را وارد کنید']"
            />
            <q-input
              v-if="mode === 'register'"
              v-model="name"
              outlined
              label="نام (اختیاری)"
            />
            <q-input
              v-model="password"
              outlined
              label="رمز عبور"
              :type="showPassword ? 'text' : 'password'"
              input-style="direction: ltr; text-align: right"
              :hint="mode === 'register' ? 'حداقل ۸ کاراکتر' : ''"
              :rules="[(v) => !!v || 'رمز عبور را وارد کنید']"
            >
              <template #append>
                <q-icon :name="showPassword ? 'visibility_off' : 'visibility'" class="cursor-pointer" @click="showPassword = !showPassword" />
              </template>
            </q-input>

            <q-banner v-if="error" rounded class="bg-red-1 text-negative">{{ error }}</q-banner>

            <q-btn
              type="submit"
              color="primary"
              unelevated
              class="full-width"
              size="lg"
              :loading="loading"
              :label="mode === 'login' ? 'ورود' : 'ثبت‌نام'"
            />
          </q-form>
        </q-card-section>
      </q-card>

      <div class="text-center q-mt-md">
        <q-btn flat no-caps color="primary" :label="mode === 'login' ? 'حساب ندارید؟ ثبت‌نام کنید' : 'حساب دارید؟ وارد شوید'" @click="toggleMode" />
      </div>
      <div class="text-center">
        <q-btn flat no-caps color="grey-7" label="مشاهده‌ی سالن‌ها بدون ورود" :to="{ name: 'salons' }" />
      </div>
    </div>
  </q-page>
</template>

<script setup>
import { ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useAuthStore } from 'src/stores/auth'

const auth = useAuthStore()
const route = useRoute()
const router = useRouter()

const mode = ref('login')
const phone = ref('')
const password = ref('')
const name = ref('')
const showPassword = ref(false)
const loading = ref(false)
const error = ref('')

function toggleMode () {
  mode.value = mode.value === 'login' ? 'register' : 'login'
  error.value = ''
}

async function submit () {
  loading.value = true
  error.value = ''

  try {
    if (mode.value === 'login') await auth.login(phone.value, password.value)
    else await auth.register(phone.value, password.value, name.value)

    router.replace(route.query.redirect || { name: 'salons' })
  } catch (e) {
    error.value = e.message
  } finally {
    loading.value = false
  }
}
</script>
