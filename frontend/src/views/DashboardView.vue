<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import { useAuthStore } from '../stores/auth'
import { useQuizStore, type QuizStatistics } from '../stores/quiz'

const auth = useAuthStore()
const store = useQuizStore()
const router = useRouter()
const errorMessage = ref('')
const statistics = ref<QuizStatistics | null>(null)
const statisticsLoading = ref(false)
const statisticsError = ref('')
let generation = 0

async function loadStatistics(): Promise<void> {
  const currentGeneration = ++generation
  statisticsLoading.value = true
  statisticsError.value = ''
  try {
    const result = await store.loadStatistics()
    if (generation === currentGeneration) statistics.value = result
  } catch {
    if (generation === currentGeneration) statisticsError.value = 'Не удалось загрузить статистику.'
  } finally {
    if (generation === currentGeneration) statisticsLoading.value = false
  }
}

onMounted(() => { void loadStatistics() })
onBeforeUnmount(() => { generation++ })

function formatDate(value: string): string {
  return new Intl.DateTimeFormat('ru-RU', { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(value))
}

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
  <section class="page-stack">
    <div class="page-heading">
      <div>
        <p class="eyebrow">Личный кабинет / Encore</p>
        <h1 class="page-title">Привет, {{ auth.user?.name }}</h1>
        <p class="page-description">Здесь начинается ваш следующий музыкальный квиз.</p>
      </div>
      <button type="button" class="button button-secondary" @click="signOut">
        Выйти
      </button>
    </div>

    <p v-if="errorMessage" role="alert" class="notice notice-error">
      {{ errorMessage }}
    </p>

    <section class="panel page-stack" aria-labelledby="statistics-title">
      <h2 id="statistics-title" class="section-title">Ваша статистика</h2>
      <p v-if="statisticsLoading" role="status" class="muted">Загрузка статистики…</p>
      <div v-else-if="statisticsError" role="alert" class="notice notice-error">
        {{ statisticsError }}
        <button type="button" class="text-link" @click="loadStatistics">Повторить</button>
      </div>
      <template v-else-if="statistics">
        <dl class="quiz-grid">
          <div class="panel-raised"><dt class="muted">Квизы</dt><dd class="section-title">{{ statistics.quiz_count }}</dd></div>
          <div class="panel-raised"><dt class="muted">Прохождения</dt><dd class="section-title">{{ statistics.attempt_count }}</dd></div>
          <div class="panel-raised"><dt class="muted">Правильные ответы</dt><dd class="section-title">{{ statistics.correct_percentage === null ? '—' : `${statistics.correct_percentage}%` }}</dd></div>
        </dl>
        <p v-if="!statistics.recent_attempts.length" class="muted">Завершённых прохождений пока нет.</p>
        <div v-else>
          <h3 class="section-title">Последние прохождения</h3>
          <ul class="page-stack mt-3">
            <li v-for="attempt in statistics.recent_attempts" :key="attempt.id" class="panel-raised">
              <RouterLink :to="{ name: 'quiz-attempts', params: { id: attempt.quiz_id } }" class="text-link">{{ attempt.quiz_title }}</RouterLink>
              <p class="muted">{{ attempt.score }} из {{ attempt.total }} · <time :datetime="attempt.created_at">{{ formatDate(attempt.created_at) }}</time></p>
            </li>
          </ul>
        </div>
      </template>
    </section>

    <div class="panel">
      <p class="eyebrow">Ваша коллекция</p>
      <h2 class="section-title mt-3">Музыка, из которой получаются вопросы</h2>
      <p class="page-description">Создавайте квизы, добавляйте аудиофрагменты и редактируйте варианты ответов.</p>
      <div class="editor-actions mt-6">
        <RouterLink :to="{ name: 'quizzes' }" class="button button-primary">Мои квизы</RouterLink>
        <RouterLink :to="{ name: 'quiz-create' }" class="button button-secondary">Создать квиз</RouterLink>
      </div>
    </div>
  </section>
</template>
