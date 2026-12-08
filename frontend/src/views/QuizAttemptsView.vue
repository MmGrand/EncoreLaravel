<script setup lang="ts">
import { ref, watch } from 'vue'
import axios from 'axios'
import { RouterLink, useRoute } from 'vue-router'
import Breadcrumbs from '../components/Breadcrumbs.vue'
import { useQuizStore, type QuizAttemptHistoryPage } from '../stores/quiz'

const route = useRoute()
const store = useQuizStore()
const history = ref<QuizAttemptHistoryPage | null>(null)
const loading = ref(false)
const error = ref('')
const forbidden = ref(false)
const page = ref(1)
let generation = 0

async function load(): Promise<void> {
  const currentGeneration = ++generation
  const id = Number(route.params.id)
  history.value = null
  error.value = ''
  forbidden.value = false
  if (!Number.isSafeInteger(id) || id < 1) {
    error.value = 'Некорректный адрес квиза.'
    loading.value = false
    return
  }

  loading.value = true
  try {
    const result = await store.loadAttempts(id, page.value)
    if (generation === currentGeneration) history.value = result
  } catch (caught) {
    if (generation === currentGeneration) {
      forbidden.value = axios.isAxiosError(caught) && [403, 404].includes(caught.response?.status ?? 0)
      if (!forbidden.value) error.value = 'Не удалось загрузить историю прохождений.'
    }
  } finally {
    if (generation === currentGeneration) loading.value = false
  }
}

watch(() => route.params.id, () => {
  page.value = 1
  void load()
}, { immediate: true })

function changePage(nextPage: number): void {
  page.value = nextPage
  void load()
}

function formatDate(value: string): string {
  return new Intl.DateTimeFormat('ru-RU', { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(value))
}
</script>

<template>
  <section class="page-stack">
    <div class="page-heading">
      <div>
        <Breadcrumbs :items="[
          { label: 'Кабинет', to: '/' },
          { label: 'Мои квизы', to: { path: '/quizzes', query: route.query } },
          { label: 'История прохождений' },
        ]" />
        <h1 class="page-title">{{ history?.meta.quiz_title ?? 'Квиз' }}</h1>
        <p class="page-description">Результаты сохраняются на момент прохождения.</p>
      </div>
    </div>

    <p v-if="loading" role="status" class="panel muted">Загрузка истории…</p>
    <div v-else-if="forbidden" class="panel">
      <p role="alert" class="notice notice-error">История прохождений этого квиза доступна только его автору.</p>
      <RouterLink :to="{ name: 'my-attempts' }" class="button button-secondary mt-5">Мои прохождения</RouterLink>
    </div>
    <div v-else-if="error" class="panel">
      <p role="alert" class="notice notice-error">{{ error }}</p>
      <button type="button" class="button button-secondary mt-5" @click="load">Попробовать ещё раз</button>
    </div>
    <template v-else-if="history">
      <div v-if="history.data.length === 0" class="panel">
        <p class="muted">Здесь пока нет завершённых прохождений.</p>
      </div>
      <ol v-else class="page-stack">
        <li v-for="attempt in history.data" :key="attempt.id" class="panel">
          <p class="eyebrow">{{ attempt.user_name ?? 'Пользователь не указан' }}</p>
          <time :datetime="attempt.created_at" class="muted">{{ formatDate(attempt.created_at) }}</time>
          <p class="section-title mt-3">Правильных ответов: {{ attempt.score }} из {{ attempt.total }}</p>
        </li>
      </ol>
      <nav v-if="history.meta.last_page > 1" aria-label="Страницы истории" class="editor-actions">
        <button type="button" class="button button-secondary" :disabled="page <= 1" @click="changePage(page - 1)">Назад</button>
        <span>Страница {{ history.meta.current_page }} из {{ history.meta.last_page }}</span>
        <button type="button" class="button button-secondary" :disabled="page >= history.meta.last_page" @click="changePage(page + 1)">Далее</button>
      </nav>
    </template>
  </section>
</template>
