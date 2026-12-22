<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import QuizPlayQuestion from './QuizPlayQuestion.vue'
import QuizPlayResult from './QuizPlayResult.vue'
import { QUESTION_TIME_MS, useQuizStore, type PlayedAnswer, type QuizPlayQuestion as PlayQuestion, type RankedPlayState } from '../stores/quiz'

const props = defineProps<{ quizId: number; title: string }>()
const store = useQuizStore()
type Preview = { status: 'preview'; total: number; index: number; question: PlayQuestion; history: PlayedAnswer[] }
const state = ref<RankedPlayState | Preview | null>(null)
const loading = ref(false)
const error = ref('')
const remaining = ref(0)
const audioStarted = ref(false)
const choiceFeedback = computed(() => {
  const answer = state.value?.status === 'answered' ? state.value.answer : null
  return answer && 'chosen_option_id' in answer ? answer : null
})
const textFeedback = computed(() => {
  const answer = state.value?.status === 'answered' ? state.value.answer : null
  return answer && 'answer_text' in answer ? answer : null
})
let deadline = 0
let timer: ReturnType<typeof setInterval> | undefined
let disposed = false
let completed: Extract<RankedPlayState, { status: 'completed' }> | null = null

function setState(value: RankedPlayState): void {
  clearInterval(timer)
  if (value.status !== 'question' || state.value?.status !== 'question' || state.value.question.id !== value.question.id) {
    audioStarted.value = false
  }
  if (value.status === 'completed' && state.value?.status === 'question') {
    const previous = state.value
    const answer = value.result.details.find(detail => detail.question_id === previous.question.id)
    if (answer?.duration_ms !== undefined) {
      completed = value
      const history = value.result.details.flatMap(detail => {
        const question = value.result.questions.find(question => question.id === detail.question_id)
        return question ? [{ question, answer: detail }] : []
      })
      state.value = { status: 'answered', index: previous.index, total: previous.total, question: previous.question, answer: { ...answer, duration_ms: answer.duration_ms }, next_question: null, history }
      return
    }
  }
  completed = null
  if (value.status === 'ready' && value.question !== null) {
    remaining.value = QUESTION_TIME_MS
    state.value = { status: 'preview', total: value.total, index: 0, question: value.question, history: value.history ?? [] }
    return
  }
  state.value = value
  if (value.status !== 'question') return
  remaining.value = value.remaining_ms
  deadline = performance.now() + value.remaining_ms
  timer = setInterval(() => {
    remaining.value = Math.max(0, deadline - performance.now())
    if (remaining.value === 0) {
      clearInterval(timer)
      void load()
    }
  }, 50)
}

async function load(): Promise<void> {
  if (loading.value) return
  loading.value = true
  error.value = ''
  try {
    const result = await store.loadRankedPlay(props.quizId)
    if (!disposed) setState(result)
  } catch {
    error.value = 'Не удалось получить состояние прохождения. Попробуйте ещё раз.'
  } finally {
    loading.value = false
  }
}

async function startPlayback(): Promise<void | string> {
  if (state.value?.status === 'question') return
  if (loading.value || state.value?.status !== 'preview') throw new Error('Вопрос недоступен.')
  const expected = state.value.question
  loading.value = true
  error.value = ''
  try {
    const result = await store.startRankedQuestion(props.quizId)
    if (disposed) throw new Error('Прохождение закрыто.')
    setState(result)
    if (result.status !== 'question' || result.question.id !== expected.id || result.question.audio_path !== expected.audio_path) {
      error.value = 'Вопрос изменился или время вышло. Обновите состояние прохождения.'
      throw new Error(error.value)
    }
    return result.playback_url
  } catch {
    if (!disposed && !error.value) error.value = 'Не удалось начать вопрос. Попробуйте ещё раз.'
    throw new Error('Не удалось начать воспроизведение.')
  } finally {
    loading.value = false
  }
}

function nextQuestion(): void {
  if (loading.value || state.value?.status !== 'answered') return
  if (completed) {
    setState(completed)
    return
  }
  if (state.value.next_question === null) {
    error.value = 'Не удалось получить следующий вопрос. Обновите состояние прохождения.'
    return
  }
  remaining.value = QUESTION_TIME_MS
  state.value = {
    status: 'preview',
    total: state.value.total,
    index: state.value.index + 1,
    question: state.value.next_question,
    history: state.value.history ?? [],
  }
}

async function answer(value: number | string | null): Promise<void> {
  if (loading.value || state.value?.status !== 'question') return
  loading.value = true
  error.value = ''
  try {
    const question = state.value.question
    const payload = question.answer_mode === 'text'
      ? { answer_text: typeof value === 'string' ? value : null }
      : { option_id: typeof value === 'number' ? value : null }
    const result = await store.answerRankedQuestion(props.quizId, question.id, payload)
    if (!disposed) setState(result)
  } catch {
    error.value = 'Не удалось сохранить ответ. Проверьте подключение и повторите попытку.'
  } finally {
    loading.value = false
  }
}

onMounted(load)
onBeforeUnmount(() => {
  disposed = true
  clearInterval(timer)
})
</script>

<template>
  <div v-if="error" role="alert" class="notice notice-error">
    {{ error }}
    <button type="button" class="text-link" :disabled="loading" @click="load">Обновить состояние</button>
  </div>
  <p v-if="loading" role="status" class="muted">Загрузка…</p>
  <div v-if="state?.status === 'ready'" class="panel">
    <p>В квизе нет вопросов.</p>
  </div>
  <QuizPlayQuestion v-else-if="state?.status === 'preview' || state?.status === 'question' || state?.status === 'answered'"
    :title="title" :question="state.question" :index="state.index" :total="state.total"
    :remaining-ms="remaining" :timer-started="state.status !== 'preview'" :answered="state.status === 'answered'"
    :selected-option-id="choiceFeedback?.chosen_option_id"
    :correct-option-id="choiceFeedback?.correct_option_id ?? null"
    :submitted-text="textFeedback?.answer_text" :text-feedback="textFeedback"
    :skipped="state.status === 'answered' && state.answer.skipped"
    :can-skip="state.status === 'question' && !loading && remaining > 0"
    :can-answer="state.status === 'question' && audioStarted && !loading && remaining > 0" :ranked="true"
    :history="state.history ?? []" :continue-label="state.status === 'answered' ? (completed ? 'Посмотреть результат' : 'Следующий трек') : undefined"
    :continuing="loading" :before-play="startPlayback" @started="audioStarted = true" @answer="answer" @continue="nextQuestion" />
  <QuizPlayResult v-else-if="state?.status === 'completed'" :quiz-id="quizId" :is-owner="false"
    :questions="state.result.questions" :result="state.result" :ranked="true" />
</template>
