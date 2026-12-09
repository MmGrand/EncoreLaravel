<script setup lang="ts">
import AudioPlayer from './AudioPlayer.vue'
import type { QuizPlayQuestion } from '../stores/quiz'

defineProps<{
  title: string
  question: QuizPlayQuestion
  index: number
  total: number
  remainingMs: number
  timerStarted: boolean
  answered: boolean
  selectedOptionId: number | null | undefined
  correctOptionId: number | null
  canAnswer: boolean
  ranked: boolean
  beforePlay?: () => Promise<void>
}>()
const emit = defineEmits<{ started: []; answer: [optionId: number] }>()
</script>

<template>
  <div class="play-question panel">
    <div class="play-question-meta">
      <div>
        <p class="play-eyebrow">ВОПРОС {{ index + 1 }} ИЗ {{ total }}</p>
        <h2 class="section-title">{{ title }}</h2>
      </div>
      <div class="play-counter" :aria-label="`Вопрос ${index + 1} из ${total}`">
        {{ String(index + 1).padStart(2, '0') }}
        <span>/ {{ String(total).padStart(2, '0') }}</span>
      </div>
    </div>

    <div class="play-question-progress" role="progressbar" aria-label="Прогресс квиза"
      :aria-valuemin="0" :aria-valuemax="100" :aria-valuenow="Math.round((index + 1) / total * 100)">
      <span :style="{ width: `${(index + 1) / total * 100}%` }" />
    </div>

    <div class="play-timer" :class="{ 'play-timer-low': remainingMs <= 5000 && !answered }">
      <div class="play-timer-line">
        <span class="play-eyebrow">
          {{ answered && selectedOptionId === null ? 'ВРЕМЯ ВЫШЛО' : answered ? 'ОТВЕТ ПРИНЯТ' : timerStarted ? 'ВРЕМЯ НА ОТВЕТ' : 'НАЖМИТЕ PLAY ДЛЯ СТАРТА' }}
        </span>
        <strong role="timer" aria-live="off">{{ answered && selectedOptionId === null ? 0 : answered ? '✓' : Math.ceil(remainingMs / 1000) }}</strong>
      </div>
      <div class="play-timer-track" role="progressbar" aria-label="Оставшееся время на ответ"
        :aria-valuemin="0" :aria-valuemax="20" :aria-valuenow="answered ? 0 : Math.ceil(remainingMs / 1000)">
        <span :style="{ width: `${Math.min(100, Math.max(0, remainingMs / 200))}%` }" />
      </div>
    </div>

    <div class="play-question-body">
      <div class="play-prompt">
        <p class="play-eyebrow">УЗНАЙТЕ МЕЛОДИЮ</p>
        <h3>{{ question.text }}</h3>
      </div>
      <AudioPlayer v-if="!answered" :key="question.id" :saved-path="question.audio_path" :audio="null"
        :before-play="beforePlay" @started="emit('started')" />
    </div>

    <p v-if="ranked && !timerStarted && !answered" class="muted text-sm">Таймер запустится при нажатии Play и будет включать загрузку аудио. После начала вопросы квиза нельзя изменить.</p>
    <p v-else-if="ranked && timerStarted && !answered" class="muted text-sm">Таймер запущен и включает загрузку аудио.</p>
    <p v-else-if="!timerStarted && !answered" class="muted text-sm">Включите аудио, чтобы выбрать ответ.</p>
    <fieldset class="play-options" :class="{ 'play-options-answered': answered }">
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
  </div>
</template>
