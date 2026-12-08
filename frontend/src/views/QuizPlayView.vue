<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import AudioPlayer from '../components/AudioPlayer.vue'
import Breadcrumbs from '../components/Breadcrumbs.vue'
import { useQuizStore, type QuizAttemptResult, type QuizForPlay } from '../stores/quiz'

const QUESTION_TIME_SECONDS = 20

const route = useRoute()
const store = useQuizStore()
const quiz = ref<QuizForPlay | null>(null)
const answers = ref<Record<number, number | null>>({})
const currentIndex = ref(0)
const result = ref<QuizAttemptResult | null>(null)
const loading = ref(false)
const submitting = ref(false)
const error = ref('')
const revealingAnswer = ref(false)
const revealError = ref('')
const correctOptionId = ref<number | null>(null)
const remainingTimeMs = ref(QUESTION_TIME_SECONDS * 1000)
const timerStarted = ref(false)
let loadGeneration = 0
let questionTimer: ReturnType<typeof setInterval> | null = null
let timerDeadline = 0
let attemptKey = ''

const currentQuestion = computed(() => quiz.value?.questions[currentIndex.value] ?? null)
const remainingSeconds = computed(() => remainingTimeMs.value / 1000)
const hasAnsweredCurrent = computed(() => {
  const question = currentQuestion.value
  return question !== null && answers.value[question.id] !== undefined
})
const canAnswer = computed(() => timerStarted.value && !hasAnsweredCurrent.value && !submitting.value)
const questionProgress = computed(() => {
  const total = quiz.value?.questions.length ?? 0
  return total > 0 ? ((currentIndex.value + 1) / total) * 100 : 0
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
  timerDeadline = Date.now() + QUESTION_TIME_SECONDS * 1000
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
    const optionId = await store.checkAnswer(currentQuiz.id, question.id, answer)
    if (generation === loadGeneration && currentQuestion.value?.id === question.id) {
      if (!question.options.some((option) => option.id === optionId)) {
        throw new Error('Вариант ответа не найден.')
      }
      correctOptionId.value = optionId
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
  remainingTimeMs.value = QUESTION_TIME_SECONDS * 1000
  correctOptionId.value = null
  revealError.value = ''
}

watch(() => route.params.id, async (routeId) => {
  const generation = ++loadGeneration
  resetQuestionTimer()
  quiz.value = null
  answers.value = {}
  currentIndex.value = 0
  result.value = null
  error.value = ''
  revealingAnswer.value = false

  const id = Number(routeId)
  if (!Number.isSafeInteger(id) || id < 1) {
    error.value = 'Некорректный адрес квиза.'
    return
  }

  attemptKey = crypto.randomUUID()
  loading.value = true
  try {
    const loaded = await store.loadForPlay(id)
    if (generation === loadGeneration) quiz.value = loaded
  } catch {
    if (generation === loadGeneration) error.value = 'Не удалось загрузить квиз для прохождения.'
  } finally {
    if (generation === loadGeneration) loading.value = false
  }
}, { immediate: true })

watch([currentIndex, quiz, result], resetQuestionTimer)
onBeforeUnmount(stopQuestionTimer)

function nextQuestion(): void {
  if (!hasAnsweredCurrent.value || correctOptionId.value === null || !quiz.value || currentIndex.value >= quiz.value.questions.length - 1) return
  currentIndex.value += 1
}

function selectOption(optionId: number): void {
  if (!currentQuestion.value || result.value || !canAnswer.value) return
  answers.value[currentQuestion.value.id] = optionId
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
  submitting.value = true
  error.value = ''
  try {
    result.value = await store.submitAttempt(currentQuiz.id, currentQuiz.questions.map((question) => ({
      question_id: question.id,
      option_id: answers.value[question.id] ?? null,
    })), attemptKey)
  } catch {
    error.value = 'Не удалось отправить ответы. Ваши выборы сохранены — попробуйте ещё раз.'
  } finally {
    submitting.value = false
  }
}

function optionText(questionId: number, optionId: number): string {
  const question = quiz.value?.questions.find((item) => item.id === questionId)
  return question?.options.find((option) => option.id === optionId)?.text ?? 'Вариант недоступен'
}
</script>

<template>
  <section class="page-stack play-page">
    <Breadcrumbs :items="[{ label: 'Кабинет', to: '/' }, { label: 'Прохождение квиза' }]" />
    <div class="play-quiz-heading">
      <div>
        <h1 class="page-title">{{ quiz?.title ?? 'Квиз' }}</h1>
      </div>
      <p v-if="quiz?.description" class="page-description">{{ quiz.description }}</p>
    </div>

    <p v-if="loading" role="status" class="panel muted">Загрузка квиза…</p>
    <p v-if="error" role="alert" class="notice notice-error">{{ error }}</p>

    <div v-if="quiz && result" class="play-result panel">
      <div class="play-result-heading">
        <p class="play-eyebrow">РЕЗУЛЬТАТ</p>
        <h2 class="section-title">Правильных ответов: {{ result.score }} из {{ result.total }}</h2>
      </div>
      <p role="status" class="notice" :class="{ 'notice-success': result.is_saved }">
        {{ result.is_saved
          ? 'В историю сохранён ваш первый результат по этому квизу.'
          : 'Это прохождение не изменило историю: в ней сохранён результат вашего первого прохождения.' }}
      </p>
      <ol class="play-review-list">
        <li v-for="detail in result.details" :key="detail.question_id" class="play-review-card">
          <h3>{{ quiz.questions.find((question) => question.id === detail.question_id)?.text }}</h3>
          <p :class="detail.is_correct ? 'play-answer-correct' : 'play-answer-incorrect'">
            {{ detail.chosen_option_id === null
              ? 'Время вышло — ответ не выбран.'
              : `Ваш ответ: ${optionText(detail.question_id, detail.chosen_option_id)}` }}
          </p>
          <p v-if="!detail.is_correct" class="play-correct-answer">
            Правильный ответ: {{ optionText(detail.question_id, detail.correct_option_id) }}
          </p>
        </li>
      </ol>
      <div class="editor-actions">
        <RouterLink :to="{ name: 'quizzes', query: route.query }" class="button button-primary">К списку квизов</RouterLink>
        <RouterLink v-if="quiz.is_owner" :to="{ name: 'quiz-attempts', params: { id: quiz.id }, query: route.query }" class="button button-secondary">История прохождений</RouterLink>
        <RouterLink v-else :to="{ name: 'my-attempts' }" class="button button-secondary">Мои прохождения</RouterLink>
      </div>
    </div>

    <div v-else-if="quiz && currentQuestion" class="play-question panel">
      <div class="play-question-meta">
        <div>
          <p class="play-eyebrow">ВОПРОС {{ currentIndex + 1 }} ИЗ {{ quiz.questions.length }}</p>
          <h2 class="section-title">{{ quiz.title }}</h2>
        </div>
        <div class="play-counter" :aria-label="`Вопрос ${currentIndex + 1} из ${quiz.questions.length}`">
          {{ String(currentIndex + 1).padStart(2, '0') }}
          <span>/ {{ String(quiz.questions.length).padStart(2, '0') }}</span>
        </div>
      </div>

      <div
        class="play-question-progress"
        role="progressbar"
        aria-label="Прогресс квиза"
        :aria-valuemin="0"
        :aria-valuemax="100"
        :aria-valuenow="Math.round(questionProgress)"
      >
        <span :style="{ width: `${questionProgress}%` }" />
      </div>

      <div
        class="play-timer"
        :class="{
          'play-timer-low': remainingSeconds <= 5 && !hasAnsweredCurrent,
          'play-timer-running': timerStarted,
          'play-timer-paused': timerStarted && hasAnsweredCurrent,
        }"
        :style="{ '--play-timer-duration': `${QUESTION_TIME_SECONDS}s` }"
      >
        <div class="play-timer-line">
          <span class="play-eyebrow">
            {{ answers[currentQuestion.id] === null ? 'ВРЕМЯ ВЫШЛО' : hasAnsweredCurrent ? 'ОТВЕТ ПРИНЯТ' : timerStarted ? 'ВРЕМЯ НА ОТВЕТ' : 'НАЖМИТЕ PLAY ДЛЯ СТАРТА' }}
          </span>
          <strong role="timer" aria-live="off">{{ answers[currentQuestion.id] === null ? 0 : hasAnsweredCurrent ? '✓' : Math.ceil(remainingSeconds) }}</strong>
        </div>
        <div
          class="play-timer-track"
          role="progressbar"
          aria-label="Оставшееся время на ответ"
          :aria-valuemin="0"
          :aria-valuemax="QUESTION_TIME_SECONDS"
          :aria-valuenow="hasAnsweredCurrent ? 0 : Math.ceil(remainingSeconds)"
        >
          <span />
        </div>
      </div>

      <div class="play-question-body">
        <div class="play-prompt">
          <p class="play-eyebrow">УЗНАЙТЕ МЕЛОДИЮ</p>
          <h3>{{ currentQuestion.text }}</h3>
        </div>
        <AudioPlayer
          v-if="!hasAnsweredCurrent"
          :key="currentQuestion.id"
          :saved-path="currentQuestion.audio_path"
          :audio="null"
          @started="startQuestionTimer"
        />
      </div>

      <p v-if="!timerStarted && !hasAnsweredCurrent" class="muted text-sm">Включите аудио, чтобы выбрать ответ.</p>
      <fieldset class="play-options" :class="{ 'play-options-answered': hasAnsweredCurrent }">
        <legend class="play-eyebrow">ВЫБЕРИТЕ ОТВЕТ</legend>
        <label
          v-for="(option, index) in currentQuestion.options"
          :key="option.id"
          class="play-option"
          :class="{
            'play-option-correct': correctOptionId === option.id,
            'play-option-incorrect': correctOptionId !== null && answers[currentQuestion.id] === option.id && correctOptionId !== option.id,
            'play-option-selected': hasAnsweredCurrent && answers[currentQuestion.id] === option.id,
            'play-option-disabled': !canAnswer,
          }"
        >
          <input
            type="radio"
            :name="`answer-${currentQuestion.id}`"
            :checked="answers[currentQuestion.id] === option.id"
            :value="option.id"
            :disabled="!canAnswer"
            @change="selectOption(option.id)"
          />
          <span class="play-option-number">{{ String(index + 1).padStart(2, '0') }}</span>
          <span class="play-option-text">{{ option.text }}</span>
          <span v-if="correctOptionId === option.id" class="sr-only">Правильный ответ</span>
          <span v-else-if="correctOptionId !== null && answers[currentQuestion.id] === option.id" class="sr-only">Неправильный ответ</span>
          <span class="play-option-indicator" aria-hidden="true">
            {{ correctOptionId === option.id ? '✓' : correctOptionId !== null && answers[currentQuestion.id] === option.id ? '✕' : '' }}
          </span>
        </label>
      </fieldset>

      <p v-if="correctOptionId !== null" role="status" class="play-answer-correct">
        {{ answers[currentQuestion.id] === correctOptionId ? 'Верно!' : `Правильный ответ: ${optionText(currentQuestion.id, correctOptionId)}` }}
      </p>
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
        v-else-if="hasAnsweredCurrent && !revealingAnswer && correctOptionId !== null && currentIndex < quiz.questions.length - 1"
        type="button"
        class="button button-primary play-next"
        @click="nextQuestion"
      >
        Следующий трек <span aria-hidden="true">→</span>
      </button>
      <button
        v-else-if="hasAnsweredCurrent && !revealingAnswer && correctOptionId !== null && !error"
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

    </div>
  </section>
</template>

<style scoped>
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
.play-timer-track span { width: 100%; }
.play-timer-running .play-timer-track span { animation: play-timer-drain var(--play-timer-duration) linear forwards; }
.play-timer-paused .play-timer-track span { animation-play-state: paused; }
@keyframes play-timer-drain { from { width: 100%; } to { width: 0%; } }
.play-timer { display: grid; gap: .5rem; }
.play-timer-line { display: flex; align-items: center; justify-content: space-between; }
.play-timer-line strong { color: var(--play-accent); font-size: 1.7rem; font-weight: 900; font-variant-numeric: tabular-nums; line-height: 1; }
.play-timer-low .play-timer-line strong { color: var(--play-danger); }
.play-timer-low .play-timer-track span { background: var(--play-danger); }
.play-timer-track { height: .55rem; background: var(--surface-raised); }
.play-question-body { display: grid; gap: .9rem; }
.play-prompt h3 { margin: .4rem 0 0; color: var(--text); font-size: clamp(1.1rem, 4vw, 1.4rem); font-weight: 800; line-height: 1.35; }
.play-prompt .play-eyebrow { color: var(--play-accent); }
.play-question-body :deep(.audio-player) { background: var(--play-card-hover); }
.play-question-body :deep(.button-primary) { background: var(--play-accent); color: var(--play-on-accent); }
.play-question-body :deep(.audio-progress) { accent-color: var(--play-accent); }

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
