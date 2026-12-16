import { defineStore } from 'pinia'
import { computed, ref } from 'vue'
import { api, getToken, setToken } from 'src/api/client'

const USER_KEY = 'cutzone_user'

export const useAuthStore = defineStore('auth', () => {
  const token = ref(getToken())
  const user = ref(JSON.parse(localStorage.getItem(USER_KEY) || 'null'))
  const isLoggedIn = computed(() => !!token.value)

  function save (data) {
    token.value = data.token
    user.value = data.user
    setToken(data.token)
    localStorage.setItem(USER_KEY, JSON.stringify(data.user))
  }

  function clear () {
    token.value = null
    user.value = null
    setToken(null)
    localStorage.removeItem(USER_KEY)
  }

  async function login (phone, password) {
    save(await api.post('/auth/login', { phone, password }))
  }

  async function register (phone, password, name) {
    save(await api.post('/auth/register', { phone, password, name: name || null }))
  }

  async function logout () {
    try {
      await api.post('/auth/logout')
    } catch (error) {
      // the token may already be invalid: just forget it locally
    }
    clear()
  }

  return { token, user, isLoggedIn, login, register, logout, clear }
})
