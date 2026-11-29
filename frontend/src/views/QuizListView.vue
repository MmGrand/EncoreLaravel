<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { useQuizStore } from '../stores/quiz'

const store = useQuizStore()
const loading = ref(true)
const deleting = ref<number | null>(null)
const error = ref('')

onMounted(async () => {
  try {
    await store.loadList()
  } catch {
    error.value = 'Не удалось загрузить список квизов.'
  } finally {
    loading.value = false
  }
})

async function remove(id: number): Promise<void> {
  if (!window.confirm('Удалить квиз и все его вопросы?')) return
  deleting.value = id
  error.value = ''
  try {
    await store.remove(id)
  } catch {
    error.value = 'Не удалось удалить квиз. Попробуйте ещё раз.'
  } finally {
    deleting.value = null
  }
}
</script>

<template>
  <section class="rounded-3xl bg-white p-7 shadow-xl shadow-slate-900/5 sm:p-10">
    <div class="flex flex-wrap items-center justify-between gap-4">
      <div>
        <RouterLink :to="{ name: 'home' }" class="text-sm text-violet-700">Личный кабинет</RouterLink>
        <h1 class="mt-2 text-3xl font-semibold">Мои квизы</h1>
      </div>
      <RouterLink :to="{ name: 'quiz-create' }" class="rounded-xl bg-violet-700 px-4 py-3 font-semibold text-white">Создать квиз</RouterLink>
    </div>
    <p v-if="error" role="alert" class="mt-5 text-rose-700">{{ error }}</p>
    <p v-if="loading" class="mt-8 text-slate-500">Загрузка…</p>
    <p v-else-if="!error && !store.quizzes.length" class="mt-8 text-slate-500">У вас пока нет квизов.</p>
    <ul v-else class="mt-8 space-y-3">
      <li v-for="quiz in store.quizzes" :key="quiz.id" class="flex flex-wrap items-center justify-between gap-4 rounded-xl border border-slate-200 p-4">
        <div>
          <h2 class="font-semibold">{{ quiz.title }}</h2>
          <p v-if="quiz.description" class="text-sm text-slate-500">{{ quiz.description }}</p>
        </div>
        <div class="flex gap-4 text-sm font-semibold">
          <RouterLink :to="{ name: 'quiz-edit', params: { id: quiz.id } }" class="text-violet-700">Редактировать</RouterLink>
          <button type="button" :disabled="deleting !== null" class="text-rose-700 disabled:opacity-50" @click="remove(quiz.id)">Удалить</button>
        </div>
      </li>
    </ul>
  </section>
</template>
