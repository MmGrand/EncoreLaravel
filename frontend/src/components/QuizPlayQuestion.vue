<script setup lang="ts">
import { computed, nextTick, onMounted, onBeforeUnmount, ref, watch } from 'vue'
import AudioPlayer from './AudioPlayer.vue'
import QuizAnswerHistory from './QuizAnswerHistory.vue'
import { QUESTION_TIME_MS, type PlayedAnswer, type QuizPlayQuestion, type QuizTextFeedback } from '../stores/quiz'

const props = defineProps<{
  title: string
  question: QuizPlayQuestion
  index: number
  total: number
  remainingMs: number
  timerStarted: boolean
  answered: boolean
  selectedOptionId: number | null | undefined
  correctOptionId: number | null
  submittedText?: string | null
  textFeedback?: QuizTextFeedback | null
  canAnswer: boolean
  canSkip: boolean
  skipped?: boolean
  ranked: boolean
  beforePlay?: () => Promise<void | string>
  loadPlaybackUrl?: () => Promise<string>
  history: PlayedAnswer[]
  continueLabel?: string
  continuing?: boolean
}>()
const emit = defineEmits<{ started: []; answer: [value: number | string | null]; continue: [] }>()
const text = ref('')
const nextButton = ref<HTMLButtonElement | null>(null)
const questionPanel = ref<HTMLElement | null>(null)
const audioPlayer = ref<InstanceType<typeof AudioPlayer> | null>(null)
const previousAnswers = computed(() => props.history.slice(0, props.index))
const correctCount = computed(() => props.history.filter(entry => entry.answer.is_correct).length)
const textMode = computed(() => props.question.answer_mode === 'text')
const timedOut = computed(() => props.answered && !props.skipped &&
  (textMode.value ? props.submittedText === null : props.selectedOptionId === null))

watch(() => props.question.id, async () => {
  text.value = ''
  await nextTick()
  questionPanel.value?.scrollIntoView?.({ block: 'start' })
  audioPlayer.value?.focusPlay?.()
})

function submitText(): void {
  const value = text.value.trim()
  if (props.canAnswer && value) emit('answer', value)
}

function onEnter(event: KeyboardEvent): void {
  if (event.key !== 'Enter' || !nextButton.value || nextButton.value.disabled || event.defaultPrevented || event.isComposing || event.altKey || event.ctrlKey || event.metaKey || event.shiftKey) return
  const target = event.target
  if (target instanceof HTMLElement && target !== nextButton.value && target.closest('a, button:not(:disabled), input:not(:disabled), textarea, select, [contenteditable], [role="button"], [role="dialog"]')) return
  event.preventDefault()
  if (!event.repeat) emit('continue')
}

onMounted(() => window.addEventListener('keydown', onEnter))
onBeforeUnmount(() => window.removeEventListener('keydown', onEnter))
</script>

<template>
  <section ref="questionPanel" class="play-question panel" :aria-label="title">
    <div class="play-question-meta">
      <div>
        <p class="play-eyebrow">ВОПРОС {{ index + 1 }} ИЗ {{ total }}</p>
        <span class="muted text-xs">{{ ranked ? 'Рейтинговое прохождение' : 'Прохождение квиза' }}</span>
      </div>
      <div class="play-counter" :aria-label="`Вопрос ${index + 1} из ${total}`">
        {{ correctCount }} <span>верно</span>
      </div>
    </div>

    <div class="play-question-progress" role="progressbar" aria-label="Прогресс квиза"
      :aria-valuemin="0" :aria-valuemax="100" :aria-valuenow="Math.round((index + 1) / total * 100)">
      <span v-for="position in total" :key="position" :class="{
        'segment-correct': history[position - 1]?.answer.is_correct,
        'segment-incorrect': history[position - 1] && !history[position - 1]?.answer.is_correct,
        'segment-current': position === index + 1 && !history[position - 1],
      }" />
    </div>

    <div class="play-prompt"><h2>{{ question.text }}</h2></div>

    <div class="play-timer" :class="{ 'play-timer-low': remainingMs <= 5000 && !answered }">
      <div class="play-timer-line">
        <span class="play-eyebrow">
          {{ skipped ? 'ВОПРОС ПРОПУЩЕН' : timedOut ? 'ВРЕМЯ ВЫШЛО' : answered ? 'ОТВЕТ ПРИНЯТ' : timerStarted ? 'ВРЕМЯ НА ОТВЕТ' : 'НАЖМИТЕ PLAY ДЛЯ СТАРТА' }}
        </span>
        <strong role="timer" aria-live="off">{{ timedOut || skipped ? 0 : answered ? '✓' : Math.ceil(remainingMs / 1000) }}</strong>
      </div>
      <div class="play-timer-track" role="progressbar" aria-label="Оставшееся время на ответ"
        :aria-valuemin="0" :aria-valuemax="QUESTION_TIME_MS / 1000" :aria-valuenow="answered ? 0 : Math.ceil(remainingMs / 1000)">
        <span :style="{ width: `${answered ? 0 : Math.min(100, Math.max(0, remainingMs * 100 / QUESTION_TIME_MS))}%` }" />
      </div>
    </div>

    <div v-if="!answered" class="play-question-body">
      <AudioPlayer ref="audioPlayer" :key="question.id" :saved-path="question.audio_path ?? ''" :audio="null"
        quiz-player :before-play="beforePlay" :load-playback-url="loadPlaybackUrl" @started="emit('started')" />
    </div>

    <p v-if="ranked && !timerStarted && !answered" class="muted text-sm">
      <template v-if="question.audio_source === 'deezer'">Сервер проверит доступность превью перед запуском таймера. </template>
      Загрузка аудио входит во время ответа.
      <template v-if="index === 0"> После старта вопросы квиза нельзя изменить.</template>
    </p>
    <p v-else-if="ranked && timerStarted && !answered && !canAnswer" class="muted text-sm">Таймер уже идёт. Дождитесь воспроизведения.</p>
    <p v-else-if="!timerStarted && !answered" class="muted text-sm">{{ textMode ? 'Включите аудио, чтобы ввести ответ.' : 'Включите аудио, чтобы выбрать ответ.' }}</p>
    <template v-if="textMode">
      <form v-if="!answered" class="flex items-end gap-2" @submit.prevent="submitText">
        <label class="field min-w-0 flex-1">Исполнитель
          <input v-model="text" class="input" type="text" enterkeyhint="send" maxlength="255" autocomplete="off"
            :disabled="!canAnswer" />
        </label>
        <button type="submit" class="button button-primary icon-button shrink-0" aria-label="Ответить"
          title="Ответить (Enter)" :disabled="!canAnswer || !text.trim()"><span aria-hidden="true">✓</span></button>
        <button type="button" class="button button-secondary icon-button shrink-0" aria-label="Пропустить"
          title="Пропустить" :disabled="!canSkip" @click="emit('answer', null)"><span aria-hidden="true">⏭</span></button>
      </form>
      <div v-if="textFeedback" class="grid gap-1" role="status">
        <p v-if="submittedText !== null && submittedText !== undefined">Ваш ответ: {{ submittedText }}</p>
        <p :class="textFeedback.is_correct ? 'play-answer-correct' : 'play-answer-incorrect'">
          {{ textFeedback.is_correct ? 'Верно!' : skipped ? 'Ответ пропущен.' : timedOut ? 'Ответ не отправлен.' : 'Ответ не засчитан.' }}
        </p>
        <p class="play-correct-answer">Исполнитель: {{ textFeedback.correct_artist }}</p>
      </div>
    </template>
    <fieldset v-else class="play-options" :class="{ 'play-options-answered': answered }">
      <legend class="play-eyebrow">ВЫБЕРИТЕ ОТВЕТ</legend>
      <label v-for="(option, optionIndex) in question.options" :key="option.id" class="play-option"
        :class="{
          'play-option-correct': correctOptionId === option.id,
          'play-option-incorrect': correctOptionId !== null && selectedOptionId === option.id && correctOptionId !== option.id,
          'play-option-selected': answered && selectedOptionId === option.id,
          'play-option-disabled': !canAnswer,
        }">
        <input type="radio" :name="`answer-${question.id}`" :checked="selectedOptionId === option.id"
          :value="option.id" :disabled="!canAnswer" @change="emit('answer', option.id)" />
        <span class="play-option-number">{{ String(optionIndex + 1).padStart(2, '0') }}</span>
        <span class="play-option-text">{{ option.text }}</span>
        <span v-if="correctOptionId === option.id" class="sr-only">Правильный ответ</span>
        <span v-else-if="correctOptionId !== null && selectedOptionId === option.id" class="sr-only">Неправильный ответ</span>
        <span class="play-option-indicator" aria-hidden="true">
          {{ correctOptionId === option.id ? '✓' : correctOptionId !== null && selectedOptionId === option.id ? '✕' : '' }}
        </span>
      </label>
    </fieldset>

    <p v-if="correctOptionId !== null" role="status" class="play-answer-correct">
      {{ selectedOptionId === correctOptionId ? 'Верно!' : `Правильный ответ: ${question.options.find(option => option.id === correctOptionId)?.text ?? 'Вариант недоступен'}` }}
    </p>
    <slot />
    <button v-if="continueLabel" ref="nextButton" type="button" class="button button-primary play-next"
      aria-keyshortcuts="Enter" :disabled="continuing" @click="emit('continue')">
      {{ continueLabel }} <kbd v-if="!continuing" class="rounded-md bg-black/10 px-2 py-0.5 text-xs" aria-hidden="true">↵ Enter</kbd>
    </button>
  </section>
  <QuizAnswerHistory :history="previousAnswers" />
</template>
