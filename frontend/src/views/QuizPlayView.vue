<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import AudioPlayer from '../components/AudioPlayer.vue'
import { useQuizStore, type QuizAttemptResult, type QuizForPlay } from '../stores/quiz'

const route = useRoute()
const store = useQuizStore()
const quiz = ref<QuizForPlay | null>(null)
const answers = ref<Record<number, number>>({})
const currentIndex = ref(0)
const result = ref<QuizAttemptResult | null>(null)
const loading = ref(false)
const submitting = ref(false)
const error = ref('')
let loadGeneration = 0

const currentQuestion = computed(() => quiz.value?.questions[currentIndex.value] ?? null)
const hasAnsweredCurrent = computed(() => {
  const question = currentQuestion.value
  return question !== null && answers.value[question.id] !== undefined
})

watch(() => route.params.id, async (routeId) => {
  const generation = ++loadGeneration
  quiz.value = null
  answers.value = {}
  currentIndex.value = 0
  result.value = null
  error.value = ''

  const id = Number(routeId)
  if (!Number.isSafeInteger(id) || id < 1) {
    error.value = 'Некорректный адрес квиза.'
    return
  }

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

function selectOption(optionId: number): void {
  if (currentQuestion.value) answers.value[currentQuestion.value.id] = optionId
}

function previousQuestion(): void {
  if (currentIndex.value > 0) currentIndex.value -= 1
}

function nextQuestion(): void {
  if (!hasAnsweredCurrent.value || !quiz.value || currentIndex.value >= quiz.value.questions.length - 1) return
  currentIndex.value += 1
}

async function submit(): Promise<void> {
  const currentQuiz = quiz.value
  if (!currentQuiz || submitting.value || currentQuiz.questions.some(({ id }) => answers.value[id] === undefined)) {
    error.value = 'Ответьте на каждый вопрос перед завершением квиза.'
    return
  }

  submitting.value = true
  error.value = ''
  try {
    result.value = await store.submitAttempt(currentQuiz.id, currentQuiz.questions.map((question) => ({
      question_id: question.id,
      option_id: answers.value[question.id]!,
    })))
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
  <section class="page-stack">
    <div>
      <RouterLink :to="{ name: 'quizzes' }" class="text-link text-sm">← К списку квизов</RouterLink>
      <p class="eyebrow mt-4">Прохождение квиза</p>
      <h1 class="page-title">{{ quiz?.title ?? 'Квиз' }}</h1>
      <p v-if="quiz?.description" class="page-description">{{ quiz.description }}</p>
    </div>

    <p v-if="loading" role="status" class="panel muted">Загрузка квиза…</p>
    <p v-if="error" role="alert" class="notice notice-error">{{ error }}</p>

    <div v-if="quiz && result" class="panel space-y-5">
      <div>
        <p class="eyebrow">Результат</p>
        <h2 class="section-title mt-2">Правильных ответов: {{ result.score }} из {{ result.total }}</h2>
      </div>
      <ol class="space-y-4">
        <li v-for="detail in result.details" :key="detail.question_id" class="panel-raised space-y-2">
          <h3 class="font-semibold">
            {{ quiz.questions.find((question) => question.id === detail.question_id)?.text }}
          </h3>
          <p :class="detail.is_correct ? 'answer-correct' : 'answer-incorrect'">
            Ваш ответ: {{ optionText(detail.question_id, detail.chosen_option_id) }}
          </p>
          <p v-if="!detail.is_correct" class="muted">
            Правильный ответ: {{ optionText(detail.question_id, detail.correct_option_id) }}
          </p>
        </li>
      </ol>
      <RouterLink :to="{ name: 'quizzes' }" class="button button-primary">К списку квизов</RouterLink>
    </div>

    <div v-else-if="quiz && currentQuestion" class="panel space-y-5">
      <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
          <p class="eyebrow">Вопрос {{ currentIndex + 1 }} из {{ quiz.questions.length }}</p>
          <h2 class="section-title mt-2">{{ currentQuestion.text }}</h2>
        </div>
      </div>
      <AudioPlayer :key="currentQuestion.id" :saved-path="currentQuestion.audio_path" :audio="null" />
      <fieldset class="space-y-3">
        <legend class="font-semibold">Выберите ответ</legend>
        <label v-for="option in currentQuestion.options" :key="option.id" class="panel-raised flex cursor-pointer items-center gap-3">
          <input
            type="radio"
            :name="`answer-${currentQuestion.id}`"
            :checked="answers[currentQuestion.id] === option.id"
            :value="option.id"
            @change="selectOption(option.id)"
          />
          <span>{{ option.text }}</span>
        </label>
      </fieldset>
      <div class="editor-actions">
        <button type="button" class="button button-secondary" :disabled="currentIndex === 0 || submitting" @click="previousQuestion">
          Назад
        </button>
        <button
          v-if="currentIndex < quiz.questions.length - 1"
          type="button"
          class="button button-primary"
          :disabled="!hasAnsweredCurrent || submitting"
          @click="nextQuestion"
        >
          Далее
        </button>
        <button
          v-else
          type="button"
          class="button button-primary"
          :disabled="submitting || !hasAnsweredCurrent"
          @click="submit"
        >
          {{ submitting ? 'Проверяем ответы…' : 'Завершить квиз' }}
        </button>
      </div>
    </div>
  </section>
</template>
