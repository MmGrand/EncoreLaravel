<script setup lang="ts">
import axios from 'axios'
import { computed, nextTick, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useAuthStore } from '../stores/auth'

const props = defineProps<{
  mode: 'login' | 'register'
}>()

const auth = useAuthStore()
const route = useRoute()
const router = useRouter()
const name = ref('')
const email = ref('')
const password = ref('')
const passwordConfirmation = ref('')
const errorMessage = ref('')
const isSubmitting = ref(false)
const form = ref<HTMLFormElement | null>(null)
type FieldName = 'name' | 'email' | 'password' | 'passwordConfirmation'
const fieldErrors = ref<Partial<Record<FieldName, string>>>({})

const isRegistering = computed(() => props.mode === 'register')

watch(() => props.mode, () => {
  errorMessage.value = ''
  fieldErrors.value = {}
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
  const errors: Partial<Record<FieldName, string>> = {}
  if (isRegistering.value && !name.value.trim()) errors.name = 'Укажите имя.'
  else if (isRegistering.value && name.value.length > 255) errors.name = 'Имя не должно превышать 255 символов.'
  const emailInput = form.value?.elements.namedItem('email')
  if (!email.value) errors.email = 'Укажите электронную почту.'
  else if (emailInput instanceof HTMLInputElement && emailInput.validity.typeMismatch) errors.email = 'Укажите корректную электронную почту.'
  if (!password.value) errors.password = 'Укажите пароль.'
  else if (isRegistering.value && password.value.length < 8) errors.password = 'Пароль должен содержать не менее 8 символов.'
  if (isRegistering.value && !passwordConfirmation.value) errors.passwordConfirmation = 'Повторите пароль.'
  else if (isRegistering.value && passwordConfirmation.value.length < 8) errors.passwordConfirmation = 'Пароль должен содержать не менее 8 символов.'
  else if (isRegistering.value && passwordConfirmation.value !== password.value) errors.passwordConfirmation = 'Пароли не совпадают.'
  fieldErrors.value = errors
  const firstError = Object.keys(errors)[0]
  if (firstError) {
    await nextTick()
    const field = form.value?.elements.namedItem(firstError)
    if (field instanceof HTMLElement) field.focus()
    return
  }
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

    const redirect = route.query.redirect
    const redirectPath = typeof redirect === 'string' && redirect.startsWith('/') && !redirect.startsWith('//')
      ? redirect
      : null
    const destination = redirectPath ? router.resolve(redirectPath) : null
    const destinationName = destination?.name
    if (redirectPath && destinationName !== 'login' && destinationName !== 'register') {
      await router.replace(redirectPath)
    } else {
      await router.replace({ name: 'home' })
    }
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

        <form ref="form" class="mt-8 space-y-5" novalidate @submit.prevent="submit">
          <label v-if="isRegistering" class="field">
            <span>Имя</span>
            <input v-model.trim="name" name="name" autocomplete="name" required maxlength="255" class="input"
              :aria-invalid="!!fieldErrors.name" :aria-describedby="fieldErrors.name ? 'name-error' : undefined" @input="delete fieldErrors.name" />
            <span v-if="fieldErrors.name" id="name-error" class="field-error" role="alert">{{ fieldErrors.name }}</span>
          </label>

          <label class="field">
            <span>Электронная почта</span>
            <input v-model.trim="email" name="email" type="email" autocomplete="email" required class="input"
              :aria-invalid="!!fieldErrors.email" :aria-describedby="fieldErrors.email ? 'email-error' : undefined" @input="delete fieldErrors.email" />
            <span v-if="fieldErrors.email" id="email-error" class="field-error" role="alert">{{ fieldErrors.email }}</span>
          </label>

          <label class="field">
            <span>Пароль</span>
            <input v-model="password" name="password" type="password" :autocomplete="isRegistering ? 'new-password' : 'current-password'" :minlength="isRegistering ? 8 : 1" required class="input"
              :aria-invalid="!!fieldErrors.password" :aria-describedby="fieldErrors.password ? 'password-error' : isRegistering ? 'password-hint' : undefined" @input="delete fieldErrors.password" />
            <span v-if="isRegistering" id="password-hint" class="muted text-xs">Не менее 8 символов.</span>
            <span v-if="fieldErrors.password" id="password-error" class="field-error" role="alert">{{ fieldErrors.password }}</span>
          </label>

          <label v-if="isRegistering" class="field">
            <span>Повторите пароль</span>
            <input v-model="passwordConfirmation" name="passwordConfirmation" type="password" autocomplete="new-password" minlength="8" required class="input"
              :aria-invalid="!!fieldErrors.passwordConfirmation" :aria-describedby="fieldErrors.passwordConfirmation ? 'password-confirmation-error' : undefined" @input="delete fieldErrors.passwordConfirmation" />
            <span v-if="fieldErrors.passwordConfirmation" id="password-confirmation-error" class="field-error" role="alert">{{ fieldErrors.passwordConfirmation }}</span>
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
          <RouterLink :to="{ name: isRegistering ? 'login' : 'register', query: route.query }" class="text-link ml-1">
            {{ isRegistering ? 'Войти' : 'Создать аккаунт' }}
          </RouterLink>
        </p>
      </div>
    </div>
  </section>
</template>
