<script setup lang="ts">
import axios from 'axios'
import { onMounted, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import QuestionCard from '../components/QuestionCard.vue'
import { useQuizStore, type Quiz, type QuizQuestion } from '../stores/quiz'

interface EditorQuestion {
  key: number
  savedAudioPath: string
  question: QuizQuestion
}

const route = useRoute()
const router = useRouter()
const store = useQuizStore()
const title = ref('')
const description = ref('')
const questions = ref<EditorQuestion[]>([])
const loading = ref(false)
const ready = ref(false)
const saving = ref(false)
const error = ref('')
const saved = ref(false)
const processing = ref<number[]>([])
let nextKey = 0
let quizId: number | undefined

function addQuestion(): void {
  questions.value.push({
    key: nextKey++,
    savedAudioPath: '',
    question: { text: '', audio_path: '', options: [{ text: '', is_correct: true }, { text: '', is_correct: false }] },
  })
}

function populate(quiz: Quiz): void {
  quizId = quiz.id
  title.value = quiz.title
  description.value = quiz.description ?? ''
  questions.value = quiz.questions.map((question) => ({
    key: nextKey++,
    savedAudioPath: question.audio_path,
    question,
  }))
}

onMounted(async () => {
  if (!route.params.id) {
    addQuestion()
    ready.value = true
    return
  }
  const id = Number(route.params.id)
  if (!Number.isSafeInteger(id) || id < 1) {
    error.value = 'Некорректный адрес квиза.'
    return
  }
  loading.value = true
  try {
    populate(await store.load(id))
    ready.value = true
  } catch {
    error.value = 'Не удалось загрузить квиз.'
  } finally {
    loading.value = false
  }
})

function setProcessing(key: number, active: boolean): void {
  processing.value = active
    ? [...processing.value.filter((item) => item !== key), key]
    : processing.value.filter((item) => item !== key)
}

function moveQuestion(index: number, direction: -1 | 1): void {
  const target = index + direction
  if (target < 0 || target >= questions.value.length) return
  const item = questions.value.splice(index, 1)[0]
  if (item) questions.value.splice(target, 0, item)
}

async function save(): Promise<void> {
  error.value = ''
  saved.value = false
  if (!questions.value.length || questions.value.some(({ question }) => !question.audio_path || question.options.filter((option) => option.is_correct).length !== 1)) {
    error.value = 'Добавьте хотя бы один вопрос, загрузите аудио и выберите один правильный ответ в каждом вопросе.'
    return
  }
  saving.value = true
  try {
    const quiz = await store.save({
      title: title.value,
      description: description.value || null,
      questions: questions.value.map(({ question }) => question),
    }, quizId)
    populate(quiz)
    if (route.name === 'quiz-create') await router.replace({ name: 'quiz-edit', params: { id: quiz.id } })
    saved.value = true
  } catch (caught) {
    if (axios.isAxiosError(caught) && caught.response?.status === 422) {
      const errors = caught.response.data.errors as Record<string, string[]> | undefined
      error.value = errors ? Object.entries(errors).map(([field, messages]) => `${field}: ${messages.join(' ')}`).join(' ') : 'Проверьте данные квиза.'
    } else {
      error.value = 'Не удалось сохранить квиз. Попробуйте ещё раз.'
    }
  } finally {
    saving.value = false
  }
}
</script>

<template>
  <section class="page-stack">
    <div>
      <RouterLink :to="{ name: 'quizzes' }" class="text-link text-sm">← К списку квизов</RouterLink>
      <h1 class="page-title">{{ quizId ? 'Редактирование квиза' : 'Новый квиз' }}</h1>
      <p class="page-description">Настройте квиз и добавьте вопросы с музыкальными фрагментами.</p>
    </div>
    <p v-if="loading" role="status" class="panel muted">Загрузка…</p>
    <p v-if="error" role="alert" class="notice notice-error">{{ error }}</p>
    <p v-if="saved" role="status" class="notice notice-success">Квиз сохранён.</p>
    <form v-if="!loading && ready" class="space-y-6" @submit.prevent="save">
      <fieldset :disabled="saving" class="space-y-6">
      <div class="panel space-y-5">
        <h2 class="section-title">О квизе</h2>
        <label class="field">Название
          <input v-model.trim="title" required maxlength="255" class="input" />
        </label>
        <label class="field">Описание
          <textarea v-model.trim="description" maxlength="2000" class="input" />
        </label>
      </div>
      <QuestionCard v-for="(item, index) in questions" :key="item.key" :question="item.question" :number="index + 1"
        :saved-audio-path="item.savedAudioPath" :can-move-up="index > 0" :can-move-down="index < questions.length - 1"
        :disabled="saving || processing.length > 0" @processing="setProcessing(item.key, $event)"
        @move="moveQuestion(index, $event)" @remove="questions.splice(index, 1)" />
      <div class="editor-actions">
        <button type="button" :disabled="saving || processing.length > 0" class="button button-secondary" @click="addQuestion">Добавить вопрос</button>
        <button type="submit" :disabled="saving || processing.length > 0" class="button button-primary">{{ saving ? 'Сохранение…' : 'Сохранить квиз' }}</button>
      </div>
      </fieldset>
    </form>
  </section>
</template>
