<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import QuizPlayQuestion from '../components/QuizPlayQuestion.vue'
import QuizPlayResult from '../components/QuizPlayResult.vue'
import RankedQuizPlay from '../components/RankedQuizPlay.vue'
import Breadcrumbs from '../components/Breadcrumbs.vue'
import { QUESTION_TIME_MS, useQuizStore, type QuizAttemptResult, type QuizForPlay, type QuizTextFeedback } from '../stores/quiz'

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
    if (question.answer_mode === 'text') {
      const feedback = await store.checkTextAnswer(currentQuiz.id, question.id, typeof answer === 'string' ? answer : null, props.guest)
      if (generation === loadGeneration && currentQuestion.value?.id === question.id) textFeedback.value = feedback
    } else {
      const optionId = await store.checkAnswer(currentQuiz.id, question.id, typeof answer === 'number' ? answer : null, props.guest)
      if (generation === loadGeneration && currentQuestion.value?.id === question.id) {
        if (!question.options.some(option => option.id === optionId)) throw new Error('Вариант ответа не найден.')
        correctOptionId.value = optionId
      }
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

async function startPractice(): Promise<void> {
  if (!quiz.value || loading.value) return
  const generation = loadGeneration
  loading.value = true
  error.value = ''
  try {
    const loaded = await store.loadForPlay(quiz.value.id)
    if (generation === loadGeneration) quiz.value = loaded
  } catch {
    if (generation === loadGeneration) error.value = 'Не удалось начать тренировочное прохождение. Попробуйте ещё раз.'
  } finally {
    if (generation === loadGeneration) loading.value = false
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

    <RankedQuizPlay v-if="!guest && quiz?.ranked" :quiz-id="quiz.id" :title="quiz.title" @practice="startPractice" />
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
      @started="startQuestionTimer" @answer="answerQuestion">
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
        v-else-if="hasAnsweredCurrent && !revealingAnswer && hasFeedback && currentIndex < quiz.questions.length - 1"
        type="button"
        class="button button-primary play-next"
        @click="nextQuestion"
      >
        Следующий трек <span aria-hidden="true">→</span>
      </button>
      <button
        v-else-if="hasAnsweredCurrent && !revealingAnswer && hasFeedback && !error"
        type="button"
        class="button button-primary play-next"
        :disabled="submitting"
        @click="submit"
      >
        {{ submitting ? 'Проверяем ответы…' : 'Посмотреть результат' }}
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

<style>
.play-page {
  --play-accent: var(--accent);
  --play-accent-muted: var(--accent-strong);
  --play-card: var(--surface);
  --play-card-hover: var(--surface-raised);
  --play-border: var(--border);
  --play-subtle: var(--muted);
  --play-success: var(--success);
  --play-danger: var(--danger);
  --play-on-accent: var(--on-accent);
  width: min(100%, 760px);
  margin: 0 auto;
  gap: 1.5rem;
}

.play-quiz-heading { display: flex; flex-wrap: wrap; align-items: end; justify-content: space-between; gap: .75rem 1.5rem; }
.play-eyebrow { margin: 0; color: var(--play-subtle); font-size: .66rem; font-weight: 850; letter-spacing: .14em; }
.play-quiz-heading .page-title { font-size: clamp(1.7rem, 5vw, 2.5rem); }
.play-quiz-heading .page-description { max-width: 24rem; margin-top: 0; font-size: .85rem; }

.play-question {
  display: grid;
  gap: 1.25rem;
  padding: clamp(1rem, 4vw, 1.75rem);
  border-color: var(--play-border);
  border-radius: 1.5rem;
  background: var(--play-card);
}

.play-question-meta { display: flex; align-items: center; justify-content: space-between; gap: 1rem; }
.play-question-meta .section-title { margin: .45rem 0 0; color: var(--text); font-size: .95rem; }
.play-question-meta .play-eyebrow { color: var(--play-accent); }
.play-counter { color: var(--text); font-size: 1.35rem; font-weight: 850; font-variant-numeric: tabular-nums; }
.play-counter span { color: var(--play-subtle); font-size: .85rem; }
.play-question-progress, .play-timer-track { overflow: hidden; height: .4rem; border-radius: 999px; background: var(--surface-raised); }
.play-question-progress span, .play-timer-track span { display: block; height: 100%; border-radius: inherit; background: var(--play-accent); }
.play-question-progress span { transition: width .25s ease; }
.play-timer { display: grid; gap: .5rem; }
.play-timer-line { display: flex; align-items: center; justify-content: space-between; }
.play-timer-line strong { color: var(--play-accent); font-size: 1.7rem; font-weight: 900; font-variant-numeric: tabular-nums; line-height: 1; }
.play-timer-low .play-timer-line strong { color: var(--play-danger); }
.play-timer-low .play-timer-track span { background: var(--play-danger); }
.play-timer-track { height: .55rem; background: var(--surface-raised); }
.play-question-body { display: grid; gap: .9rem; }
.play-prompt h3 { margin: .4rem 0 0; color: var(--text); font-size: clamp(1.1rem, 4vw, 1.4rem); font-weight: 800; line-height: 1.35; }
.play-prompt .play-eyebrow { color: var(--play-accent); }
.play-question-body .audio-player { background: var(--play-card-hover); }
.play-question-body .button-primary { background: var(--play-accent); color: var(--play-on-accent); }
.play-question-body .audio-progress { accent-color: var(--play-accent); }

.play-options { display: grid; gap: .65rem; margin: 0; padding: 0; border: 0; }
.play-options legend { margin-bottom: .15rem; }
.play-option {
  display: grid;
  grid-template-columns: 2.5rem minmax(0, 1fr) 1.4rem;
  align-items: center;
  gap: .8rem;
  min-height: 4.1rem;
  padding: .7rem .9rem;
  border: 1px solid var(--play-border);
  border-radius: 1.1rem;
  background: var(--play-card-hover);
  cursor: pointer;
  transition: background .15s, border-color .15s, transform .15s;
}
.play-option:not(.play-option-disabled):hover { transform: translateY(-1px); border-color: var(--play-accent); background: var(--surface-input); }
.play-option-disabled { cursor: default; }
.play-options-answered .play-option:not(.play-option-selected):not(.play-option-correct) { opacity: .65; }
.play-option input { position: absolute; width: 1px; height: 1px; overflow: hidden; clip: rect(0, 0, 0, 0); white-space: nowrap; clip-path: inset(50%); }
.play-option:not(.play-option-disabled):focus-within { outline: 3px solid var(--play-accent); outline-offset: 3px; }
.play-option-selected { border-color: var(--play-accent); }
.play-option-correct { border-color: var(--play-success); background: var(--play-card-hover); }
.play-option-incorrect { border-color: var(--play-danger); background: var(--play-card-hover); }
.play-option-number { color: var(--play-subtle); font-size: .75rem; font-weight: 850; font-variant-numeric: tabular-nums; }
.play-option-text { color: var(--text); font-size: .95rem; font-weight: 700; overflow-wrap: anywhere; }
.play-option-indicator { display: grid; width: 1.35rem; height: 1.35rem; place-items: center; border: 1px solid var(--border); border-radius: 50%; color: var(--play-on-accent); font-size: .8rem; font-weight: 900; }
.play-option-correct .play-option-indicator { border-color: var(--play-success); background: var(--play-success); }
.play-option-incorrect .play-option-indicator { border-color: var(--play-danger); background: var(--play-danger); }
.play-next { margin-left: auto; }
.play-next.button-primary { background: var(--play-accent); color: var(--play-on-accent); }
.play-next.button-primary:hover:not(:disabled) { background: var(--play-accent-muted); }

.play-result { display: grid; gap: 1.25rem; border-color: var(--play-border); background: var(--play-card); }
.play-result-heading .play-eyebrow { margin-bottom: .5rem; color: var(--play-accent); }
.play-result-heading .section-title { margin: 0; color: var(--text); }
.play-review-list { display: grid; gap: .75rem; margin: 0; padding: 0; list-style: none; }
.play-review-card { display: grid; gap: .45rem; padding: 1rem; border: 1px solid transparent; border-radius: 1rem; background: var(--play-card-hover); }
.play-review-card h3, .play-review-card p { margin: 0; overflow-wrap: anywhere; }
.play-review-card h3 { color: var(--text); font-size: .95rem; }
.play-answer-correct { color: var(--play-success); font-size: .85rem; font-weight: 700; }
.play-answer-incorrect { color: var(--danger); font-size: .85rem; font-weight: 700; }
.play-correct-answer { color: var(--text); font-size: .85rem; }
.play-result .button-primary { justify-self: start; background: var(--play-accent); color: var(--play-on-accent); }

@media (max-width: 480px) {
  .play-option { grid-template-columns: 2rem minmax(0, 1fr) 1.35rem; gap: .55rem; padding-inline: .7rem; }
  .play-question { border-radius: 1.1rem; }
}
</style>
