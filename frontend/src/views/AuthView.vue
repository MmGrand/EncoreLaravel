<script setup lang="ts">
import axios from 'axios'
import { computed, ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import { useAuthStore } from '../stores/auth'

const props = defineProps<{
  mode: 'login' | 'register'
}>()

const auth = useAuthStore()
const router = useRouter()
const name = ref('')
const email = ref('')
const password = ref('')
const passwordConfirmation = ref('')
const errorMessage = ref('')
const isSubmitting = ref(false)

const isRegistering = computed(() => props.mode === 'register')

watch(() => props.mode, () => {
  errorMessage.value = ''
})

function getErrorMessage(error: unknown): string {
  if (axios.isAxiosError(error)) {
    if (error.response?.status === 429) {
      return 'Слишком много попыток. Попробуйте позже.'
    }

    const errors = error.response?.data?.errors as Record<string, string[]> | undefined
    const validationMessage = errors ? Object.values(errors).flat().join(' ') : ''

    return validationMessage || 'Не удалось выполнить запрос. Попробуйте ещё раз.'
  }

  return 'Не удалось связаться с сервером. Проверьте подключение и повторите попытку.'
}

async function submit(): Promise<void> {
  errorMessage.value = ''
  isSubmitting.value = true

  try {
    if (isRegistering.value) {
      await auth.register({
        name: name.value,
        email: email.value,
        password: password.value,
        password_confirmation: passwordConfirmation.value,
      })
    } else {
      await auth.login({ email: email.value, password: password.value })
    }

    await router.replace({ name: 'home' })
  } catch (error) {
    errorMessage.value = getErrorMessage(error)
  } finally {
    isSubmitting.value = false
  }
}
</script>

<template>
  <section class="panel auth-layout">
    <div class="auth-intro">
      <p class="eyebrow">Encore / Музыкальные квизы</p>
      <div>
        <h1 class="page-title">Музыка превращается в игру.</h1>
        <p class="page-description">Собирайте собственные музыкальные раунды и проверяйте, кто узнает мелодию первым.</p>
      </div>
      <p class="muted text-sm">Создавайте. Слушайте. Угадывайте.</p>
    </div>

    <div class="auth-form">
      <div>
        <p class="eyebrow">{{ isRegistering ? 'Новый аккаунт' : 'С возвращением' }}</p>
        <h2 class="mt-3 text-3xl font-bold tracking-tight">
          {{ isRegistering ? 'Создайте аккаунт' : 'Войдите в Encore' }}
        </h2>
        <p class="muted mt-2 text-sm leading-6">
          {{ isRegistering ? 'Начните собирать свои музыкальные квизы.' : 'Ваши квизы уже ждут вас.' }}
        </p>

        <form class="mt-8 space-y-5" @submit.prevent="submit">
          <label v-if="isRegistering" class="field">
            <span>Имя</span>
            <input v-model.trim="name" autocomplete="name" required maxlength="255" class="input" />
          </label>

          <label class="field">
            <span>Электронная почта</span>
            <input v-model.trim="email" type="email" autocomplete="email" required class="input" />
          </label>

          <label class="field">
            <span>Пароль</span>
            <input v-model="password" type="password" :autocomplete="isRegistering ? 'new-password' : 'current-password'" :minlength="isRegistering ? 8 : 1" required class="input" />
            <span v-if="isRegistering" class="muted text-xs">Не менее 8 символов.</span>
          </label>

          <label v-if="isRegistering" class="field">
            <span>Повторите пароль</span>
            <input v-model="passwordConfirmation" type="password" autocomplete="new-password" minlength="8" required class="input" />
          </label>

          <p v-if="errorMessage" role="alert" class="notice notice-error">
            {{ errorMessage }}
          </p>

          <button type="submit" :disabled="isSubmitting" class="button button-primary w-full">
            {{ isSubmitting ? 'Подождите…' : isRegistering ? 'Зарегистрироваться' : 'Войти' }}
          </button>
        </form>

        <p class="muted mt-7 text-center text-sm">
          {{ isRegistering ? 'Уже есть аккаунт?' : 'Впервые здесь?' }}
          <RouterLink :to="{ name: isRegistering ? 'login' : 'register' }" class="text-link ml-1">
            {{ isRegistering ? 'Войти' : 'Создать аккаунт' }}
          </RouterLink>
        </p>
      </div>
    </div>
  </section>
</template>
