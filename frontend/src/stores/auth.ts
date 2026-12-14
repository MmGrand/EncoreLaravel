import axios from 'axios'
import { defineStore } from 'pinia'
import { ref } from 'vue'
import { api, initializeCsrf } from '../lib/api'

export interface User {
  id: number
  name: string
  email: string
  deezer_enabled?: boolean
}

interface UserResponse {
  data: User
}

interface Credentials {
  email: string
  password: string
}

interface Registration extends Credentials {
  name: string
  password_confirmation: string
}

export const useAuthStore = defineStore('auth', () => {
  const user = ref<User | null>(null)
  const initialized = ref(false)

  async function loadCurrentUser(): Promise<void> {
    try {
      const response = await api.get<UserResponse>('/user')
      user.value = response.data.data
      initialized.value = true
    } catch (error) {
      if (axios.isAxiosError(error) && error.response?.status === 401) {
        user.value = null
        initialized.value = true
        return
      }

      throw error
    }
  }

  async function login(credentials: Credentials): Promise<void> {
    await initializeCsrf()
    const response = await api.post<UserResponse>('/login', credentials)
    user.value = response.data.data
    initialized.value = true
  }

  async function register(registration: Registration): Promise<void> {
    await initializeCsrf()
    const response = await api.post<UserResponse>('/register', registration)
    user.value = response.data.data
    initialized.value = true
  }

  async function logout(): Promise<void> {
    await api.post('/logout')
    user.value = null
    initialized.value = true
  }

  return { user, initialized, loadCurrentUser, login, register, logout }
})
