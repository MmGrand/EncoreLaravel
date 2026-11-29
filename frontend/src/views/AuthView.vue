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
  <section class="mx-auto grid max-w-5xl overflow-hidden rounded-3xl bg-white shadow-xl shadow-slate-900/5 lg:grid-cols-[1.05fr_0.95fr]">
    <div class="relative hidden min-h-[570px] flex-col justify-between overflow-hidden bg-violet-950 p-10 text-white lg:flex">
      <div class="absolute -right-20 -top-20 size-80 rounded-full bg-fuchsia-500/30 blur-3xl" />
      <div class="absolute -bottom-24 -left-20 size-80 rounded-full bg-indigo-400/30 blur-3xl" />
      <div class="relative">
        <p class="text-sm font-semibold uppercase tracking-[0.24em] text-violet-200">Encore</p>
        <h1 class="mt-24 max-w-md text-5xl font-semibold leading-tight tracking-tight">
          Музыка превращается в игру.
        </h1>
      </div>
      <div class="relative">
        <div class="mb-5 flex items-end gap-2" aria-hidden="true">
          <span v-for="height in [24, 42, 30, 58, 38, 68, 34, 50, 26, 44]" :key="height" class="w-2 rounded-full bg-violet-300/80" :style="{ height: `${height}px` }" />
        </div>
        <p class="max-w-sm text-sm leading-6 text-violet-100/80">Собирайте собственные музыкальные раунды и проверяйте, кто узнает мелодию первым.</p>
      </div>
    </div>

    <div class="flex items-center px-6 py-10 sm:px-12 lg:px-14">
      <div class="mx-auto w-full max-w-sm">
        <p class="text-sm font-semibold text-violet-700">{{ isRegistering ? 'Новый аккаунт' : 'С возвращением' }}</p>
        <h2 class="mt-2 text-3xl font-semibold tracking-tight text-slate-950">
          {{ isRegistering ? 'Создайте аккаунт' : 'Войдите в Encore' }}
        </h2>
        <p class="mt-2 text-sm leading-6 text-slate-500">
          {{ isRegistering ? 'Начните собирать свои музыкальные квизы.' : 'Ваши квизы уже ждут вас.' }}
        </p>

        <form class="mt-8 space-y-5" @submit.prevent="submit">
          <label v-if="isRegistering" class="block space-y-2">
            <span class="text-sm font-medium text-slate-700">Имя</span>
            <input v-model.trim="name" autocomplete="name" required maxlength="255" class="w-full rounded-xl border border-slate-200 bg-white px-4 py-3 outline-none transition focus:border-violet-500 focus:ring-4 focus:ring-violet-100" />
          </label>

          <label class="block space-y-2">
            <span class="text-sm font-medium text-slate-700">Электронная почта</span>
            <input v-model.trim="email" type="email" autocomplete="email" required class="w-full rounded-xl border border-slate-200 bg-white px-4 py-3 outline-none transition focus:border-violet-500 focus:ring-4 focus:ring-violet-100" />
          </label>

          <label class="block space-y-2">
            <span class="text-sm font-medium text-slate-700">Пароль</span>
            <input v-model="password" type="password" :autocomplete="isRegistering ? 'new-password' : 'current-password'" :minlength="isRegistering ? 8 : 1" required class="w-full rounded-xl border border-slate-200 bg-white px-4 py-3 outline-none transition focus:border-violet-500 focus:ring-4 focus:ring-violet-100" />
            <span v-if="isRegistering" class="block text-xs text-slate-500">Не менее 8 символов.</span>
          </label>

          <label v-if="isRegistering" class="block space-y-2">
            <span class="text-sm font-medium text-slate-700">Повторите пароль</span>
            <input v-model="passwordConfirmation" type="password" autocomplete="new-password" minlength="8" required class="w-full rounded-xl border border-slate-200 bg-white px-4 py-3 outline-none transition focus:border-violet-500 focus:ring-4 focus:ring-violet-100" />
          </label>

          <p v-if="errorMessage" role="alert" class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700">
            {{ errorMessage }}
          </p>

          <button type="submit" :disabled="isSubmitting" class="flex w-full items-center justify-center rounded-xl bg-violet-700 px-5 py-3.5 font-semibold text-white shadow-lg shadow-violet-700/20 transition hover:bg-violet-800 disabled:cursor-wait disabled:opacity-60">
            {{ isSubmitting ? 'Подождите…' : isRegistering ? 'Зарегистрироваться' : 'Войти' }}
          </button>
        </form>

        <p class="mt-7 text-center text-sm text-slate-500">
          {{ isRegistering ? 'Уже есть аккаунт?' : 'Впервые здесь?' }}
          <RouterLink :to="{ name: isRegistering ? 'login' : 'register' }" class="ml-1 font-semibold text-violet-700 hover:text-violet-900">
            {{ isRegistering ? 'Войти' : 'Создать аккаунт' }}
          </RouterLink>
        </p>
      </div>
    </div>
  </section>
</template>
