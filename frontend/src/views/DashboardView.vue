<script setup lang="ts">
import { ref } from 'vue'
import { useRouter } from 'vue-router'
import { useAuthStore } from '../stores/auth'

const auth = useAuthStore()
const router = useRouter()
const errorMessage = ref('')

async function signOut(): Promise<void> {
  errorMessage.value = ''

  try {
    await auth.logout()
    await router.replace({ name: 'login' })
  } catch {
    errorMessage.value = 'Не удалось выйти. Проверьте подключение и повторите попытку.'
  }
}

</script>

<template>
  <section class="rounded-3xl bg-white p-7 shadow-xl shadow-slate-900/5 sm:p-10">
    <div class="flex flex-col justify-between gap-6 sm:flex-row sm:items-start">
      <div>
        <p class="text-sm font-semibold text-violet-700">Личный кабинет</p>
        <h1 class="mt-2 text-3xl font-semibold tracking-tight text-slate-950">Привет, {{ auth.user?.name }}</h1>
        <p class="mt-2 max-w-xl text-slate-500">Создавайте музыкальные квизы и редактируйте вопросы.</p>
      </div>
      <button type="button" class="rounded-xl border border-slate-200 px-4 py-2.5 text-sm font-semibold text-slate-700 transition hover:border-violet-300 hover:text-violet-800" @click="signOut">
        Выйти
      </button>
    </div>

    <p v-if="errorMessage" role="alert" class="mt-6 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700">
      {{ errorMessage }}
    </p>

    <div class="mt-10">
      <RouterLink :to="{ name: 'quizzes' }" class="inline-flex rounded-xl bg-violet-700 px-5 py-3 font-semibold text-white hover:bg-violet-800">Мои квизы</RouterLink>
    </div>
  </section>
</template>
