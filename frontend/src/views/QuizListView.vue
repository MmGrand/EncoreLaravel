<script setup lang="ts">
import { onMounted, ref } from 'vue'
import ConfirmDialog from '../components/ConfirmDialog.vue'
import { useConfirm } from '../lib/confirm'
import { useQuizStore } from '../stores/quiz'

const store = useQuizStore()
const loading = ref(true)
const deleting = ref<number | null>(null)
const error = ref('')
const { message: confirmMessage, requestConfirmation, finish: finishConfirm } = useConfirm()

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
  if (!await requestConfirmation('Удалить квиз, все его вопросы и историю прохождений?')) return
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
  <section class="page-stack">
    <ConfirmDialog v-if="confirmMessage" :message="confirmMessage" @resolve="finishConfirm" />
    <div class="page-heading">
      <div>
        <p class="eyebrow">Ваша коллекция</p>
        <h1 class="page-title">Мои квизы</h1>
        <p class="page-description">Все ваши музыкальные идеи в одном месте.</p>
      </div>
      <RouterLink :to="{ name: 'quiz-create' }" class="button button-primary">Создать квиз</RouterLink>
    </div>
    <p v-if="error" role="alert" class="notice notice-error">{{ error }}</p>
    <p v-if="loading" role="status" class="panel muted">Загрузка…</p>
    <div v-else-if="!error && !store.quizzes.length" class="panel">
      <h2 class="section-title">У вас пока нет квизов.</h2>
      <p class="page-description">Создайте первый квиз и наполните его музыкой.</p>
      <RouterLink :to="{ name: 'quiz-create' }" class="button button-secondary mt-5">Создать квиз</RouterLink>
    </div>
    <ul v-else class="quiz-grid">
      <li v-for="quiz in store.quizzes" :key="quiz.id" class="panel quiz-card">
        <div>
          <p class="eyebrow">Квиз</p>
          <h2 class="section-title mt-3">{{ quiz.title }}</h2>
          <p v-if="quiz.description" class="muted mt-2 text-sm leading-6">{{ quiz.description }}</p>
        </div>
        <div class="quiz-card-actions">
          <RouterLink :to="{ name: 'quiz-play', params: { id: quiz.id } }" class="text-link">Пройти</RouterLink>
          <RouterLink :to="{ name: 'quiz-attempts', params: { id: quiz.id } }" class="text-link">История</RouterLink>
          <RouterLink :to="{ name: 'quiz-edit', params: { id: quiz.id } }" class="text-link">Редактировать</RouterLink>
          <button type="button" :disabled="deleting !== null" class="danger-link" @click="remove(quiz.id)">Удалить</button>
        </div>
      </li>
    </ul>
  </section>
</template>
