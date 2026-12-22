<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import QuizPlayQuestion from '../components/QuizPlayQuestion.vue'
import QuizPlayResult from '../components/QuizPlayResult.vue'
import RankedQuizPlay from '../components/RankedQuizPlay.vue'
import Breadcrumbs from '../components/Breadcrumbs.vue'
import { QUESTION_TIME_MS, useQuizStore, type PlayedAnswer, type QuizAttemptDetail, type QuizAttemptResult, type QuizForPlay, type QuizTextFeedback } from '../stores/quiz'

const props = defineProps<{ guest?: boolean }>()
const route = useRoute()
const store = useQuizStore()
const quiz = ref<QuizForPlay | null>(null)
const answers = ref<Record<number, number | string | null>>({})
const currentIndex = ref(0)
const result = ref<QuizAttemptResult | null>(null)
const loading = ref(false)
const submitting = ref(false)
const error = ref('')
const revealingAnswer = ref(false)
const revealError = ref('')
const correctOptionId = ref<number | null>(null)
const textFeedback = ref<QuizTextFeedback | null>(null)
const history = ref<PlayedAnswer[]>([])
const remainingTimeMs = ref(QUESTION_TIME_MS)
const skippedQuestions = new Set<number>()
const timerStarted = ref(false)
const replay = ref(0)
let loadGeneration = 0
let questionTimer: ReturnType<typeof setInterval> | null = null
let timerDeadline = 0
let attemptKey = ''

const currentQuestion = computed(() => quiz.value?.questions[currentIndex.value] ?? null)
const currentAnswer = computed(() => currentQuestion.value === null ? undefined : answers.value[currentQuestion.value.id])
const hasAnsweredCurrent = computed(() => currentAnswer.value !== undefined)
const hasFeedback = computed(() => correctOptionId.value !== null || textFeedback.value !== null)
const canAnswer = computed(() => timerStarted.value && remainingTimeMs.value > 0 && !hasAnsweredCurrent.value && !submitting.value)
const continueLabel = computed(() => {
  if (!quiz.value || !hasAnsweredCurrent.value || revealingAnswer.value || !hasFeedback.value || error.value) return undefined
  if (currentIndex.value < quiz.value.questions.length - 1) return 'Следующий трек'
  return submitting.value ? 'Проверяем ответы…' : 'Посмотреть результат'
})

function stopQuestionTimer(): void {
  if (questionTimer !== null) {
    clearInterval(questionTimer)
    questionTimer = null
  }
}

function startQuestionTimer(): void {
  const question = currentQuestion.value
  if (!question || timerStarted.value || hasAnsweredCurrent.value || result.value) return

  stopQuestionTimer()
  timerDeadline = Date.now() + QUESTION_TIME_MS
  timerStarted.value = true
  questionTimer = setInterval(() => {
    remainingTimeMs.value = Math.max(timerDeadline - Date.now(), 0)
    if (remainingTimeMs.value > 0) return

    stopQuestionTimer()
    answers.value[question.id] = null
    void revealAnswer()
  }, 50)
}

async function revealAnswer(): Promise<void> {
  const currentQuiz = quiz.value
  const question = currentQuestion.value
  if (!currentQuiz || !question || revealingAnswer.value) return
  const answer = answers.value[question.id]
  if (answer === undefined) return

  const generation = loadGeneration
  revealingAnswer.value = true
  revealError.value = ''
  try {
    let detail: QuizAttemptDetail
    const common = { question_id: question.id, skipped: skippedQuestions.has(question.id) }
    if (question.answer_mode === 'text') {
      const submittedText = typeof answer === 'string' ? answer : null
      const feedback = await store.checkTextAnswer(currentQuiz.id, question.id, submittedText, props.guest)
      detail = { ...common, ...feedback, answer_text: submittedText }
    } else {
      const chosenOptionId = typeof answer === 'number' ? answer : null
      const optionId = await store.checkAnswer(currentQuiz.id, question.id, chosenOptionId, props.guest)
      if (!question.options.some(option => option.id === optionId)) throw new Error('Вариант ответа не найден.')
      detail = { ...common, correct_option_id: optionId, chosen_option_id: chosenOptionId, is_correct: chosenOptionId === optionId }
    }
    if (generation !== loadGeneration || currentQuestion.value?.id !== question.id) return
    if ('answer_text' in detail) textFeedback.value = detail
    else correctOptionId.value = detail.correct_option_id
    if (!history.value.some(entry => entry.question.id === question.id)) {
      history.value.push({ question, answer: detail })
    }
  } catch {
    if (generation === loadGeneration && currentQuestion.value?.id === question.id) {
      revealError.value = 'Не удалось получить правильный ответ. Попробуйте ещё раз.'
    }
  } finally {
    if (generation === loadGeneration) revealingAnswer.value = false
  }
}

function resetQuestionTimer(): void {
  stopQuestionTimer()
  timerStarted.value = false
  remainingTimeMs.value = QUESTION_TIME_MS
  correctOptionId.value = null
  textFeedback.value = null
  revealError.value = ''
}

watch([() => route.params.id, () => props.guest, replay], async ([routeId, guest]) => {
  const generation = ++loadGeneration
  resetQuestionTimer()
  quiz.value = null
  answers.value = {}
  history.value = []
  skippedQuestions.clear()
  currentIndex.value = 0
  result.value = null
  error.value = ''
  revealingAnswer.value = false
  submitting.value = false

  const id = Number(routeId)
  if (!Number.isSafeInteger(id) || id < 1) {
    error.value = 'Некорректный адрес квиза.'
    return
  }

  attemptKey = guest ? '' : crypto.randomUUID()
  loading.value = true
  try {
    const loaded = await store.loadForPlay(id, guest)
    if (generation === loadGeneration) quiz.value = loaded
  } catch {
    if (generation === loadGeneration) error.value = 'Не удалось загрузить квиз для прохождения.'
  } finally {
    if (generation === loadGeneration) loading.value = false
  }
}, { immediate: true })

watch([currentIndex, quiz, result], resetQuestionTimer)
onBeforeUnmount(() => {
  loadGeneration++
  stopQuestionTimer()
})

function loadGuestAudio(): Promise<string> {
  if (!quiz.value || !currentQuestion.value) return Promise.reject(new Error('Вопрос недоступен.'))
  return store.loadGuestAudio(quiz.value.id, currentQuestion.value.id)
}

function nextQuestion(): void {
  if (!hasAnsweredCurrent.value || !hasFeedback.value || !quiz.value || currentIndex.value >= quiz.value.questions.length - 1) return
  currentIndex.value += 1
}

function continuePlay(): void {
  if (!quiz.value || !hasAnsweredCurrent.value || !hasFeedback.value || revealingAnswer.value || submitting.value) return
  if (currentIndex.value < quiz.value.questions.length - 1) nextQuestion()
  else void submit()
}

function answerQuestion(answer: number | string | null): void {
  if (!currentQuestion.value || result.value || !canAnswer.value || Date.now() >= timerDeadline) return
  answers.value[currentQuestion.value.id] = answer
  if (answer === null) skippedQuestions.add(currentQuestion.value.id)
  stopQuestionTimer()
  void revealAnswer()
}

async function submit(): Promise<void> {
  const currentQuiz = quiz.value
  if (!currentQuiz || submitting.value || currentQuiz.questions.some(({ id }) => answers.value[id] === undefined)) {
    error.value = 'Ответьте на каждый вопрос перед завершением квиза.'
    return
  }

  stopQuestionTimer()
  const generation = loadGeneration
  submitting.value = true
  error.value = ''
  try {
    const submitted = await store.submitAttempt(currentQuiz.id, currentQuiz.questions.map((question) => {
      const answer = answers.value[question.id]
      return question.answer_mode === 'text'
        ? { question_id: question.id, answer_text: typeof answer === 'string' ? answer : null }
        : { question_id: question.id, option_id: typeof answer === 'number' ? answer : null }
    }), attemptKey, props.guest)
    if (generation === loadGeneration) {
      result.value = {
        ...submitted,
        details: submitted.details.map(detail => skippedQuestions.has(detail.question_id) ? { ...detail, skipped: true } : detail),
      }
    }
  } catch {
    if (generation === loadGeneration) {
      error.value = currentQuiz.questions.some(question => question.answer_mode === 'text')
        ? 'Не удалось отправить ответы. Введённые ответы сохранены в текущем прохождении. Попробуйте ещё раз.'
        : 'Не удалось отправить ответы. Ваши выборы сохранены — попробуйте ещё раз.'
    }
  } finally {
    if (generation === loadGeneration) submitting.value = false
  }
}

</script>

<template>
  <section class="page-stack play-page">
    <Breadcrumbs :items="[{ label: 'Прохождение квиза' }]" />
    <div class="play-quiz-heading">
      <div>
        <h1 class="page-title">{{ quiz?.title ?? 'Квиз' }}</h1>
      </div>
      <p v-if="quiz?.description" class="page-description">{{ quiz.description }}</p>
    </div>

    <p v-if="loading" role="status" class="panel muted">Загрузка квиза…</p>
    <p v-if="error" role="alert" class="notice notice-error">{{ error }}</p>

    <RankedQuizPlay v-if="!guest && quiz?.ranked" :quiz-id="quiz.id" :title="quiz.title" />
    <QuizPlayResult v-else-if="quiz && result" :quiz-id="quiz.id" :is-owner="quiz.is_owner"
      :questions="quiz.questions" :result="result" :ranked="false" :guest="guest"
      :unsaved="quiz.publication_mode === 'guest'" @practice="replay++" />

    <QuizPlayQuestion v-else-if="quiz && currentQuestion"
      :title="quiz.title" :question="currentQuestion" :index="currentIndex" :total="quiz.questions.length"
      :remaining-ms="remainingTimeMs" :timer-started="timerStarted" :answered="hasAnsweredCurrent"
      :selected-option-id="typeof currentAnswer === 'string' ? undefined : currentAnswer" :correct-option-id="correctOptionId"
      :submitted-text="typeof currentAnswer === 'number' ? undefined : currentAnswer" :text-feedback="textFeedback"
      :can-answer="canAnswer" :can-skip="canAnswer" :skipped="hasAnsweredCurrent && skippedQuestions.has(currentQuestion.id)"
      :ranked="false" :load-playback-url="guest ? loadGuestAudio : undefined"
      :history="history" :continue-label="continueLabel"
      :continuing="submitting" @started="startQuestionTimer" @answer="answerQuestion" @continue="continuePlay">
      <p v-if="revealingAnswer" role="status" class="muted">Загружаем правильный ответ…</p>
      <p v-if="revealError" role="alert" class="notice notice-error">{{ revealError }}</p>
      <button
        v-if="hasAnsweredCurrent && revealError"
        type="button"
        class="button button-primary play-next"
        @click="revealAnswer"
      >
        Повторить загрузку ответа
      </button>
      <button
        v-else-if="hasAnsweredCurrent && error && !result"
        type="button"
        class="button button-primary play-next"
        :disabled="submitting"
        @click="submit"
      >
        {{ submitting ? 'Проверяем ответы…' : 'Повторить отправку' }}
      </button>
      <p v-else-if="hasAnsweredCurrent && submitting" role="status" class="muted">Проверяем ответы…</p>

    </QuizPlayQuestion>
  </section>
</template>

<style src="./QuizPlayView.css"></style>
