<script setup lang="ts">
import { useRoute } from 'vue-router'
import type { QuizAttemptResult, QuizPlayQuestion, RankedResult } from '../stores/quiz'

const props = defineProps<{
  quizId: number
  isOwner: boolean
  questions: QuizPlayQuestion[]
  result: QuizAttemptResult | RankedResult
  ranked: boolean
  guest?: boolean
  unsaved?: boolean
}>()
defineEmits<{ practice: [] }>()
const route = useRoute()

function optionText(questionId: number, optionId: number): string {
  return props.questions.find(question => question.id === questionId)?.options.find(option => option.id === optionId)?.text ?? 'Вариант недоступен'
}

function resultMessage(): string {
  if (props.ranked) return 'Результат сохранён в турнирной таблице.'
  if (props.guest || props.unsaved) return 'Результат этого прохождения не сохранён.'
  if (props.isOwner) return 'Тренировочное прохождение. Результат не учитывается в рейтинге и статистике.'
  if (props.result.is_saved) return 'В историю сохранён ваш первый результат по этому квизу.'
  return 'Это прохождение не изменило историю: в ней сохранён результат вашего первого прохождения.'
}
</script>

<template>
  <div class="play-result panel">
    <div class="play-result-heading">
      <p class="play-eyebrow">РЕЗУЛЬТАТ</p>
      <h2 class="section-title">Правильных ответов: {{ result.score }} из {{ result.total }}</h2>
    </div>
    <p v-if="'duration_ms' in result">Общее время: {{ (result.duration_ms / 1000).toFixed(3) }} с</p>
    <p role="status" class="notice">
      {{ resultMessage() }}
    </p>
    <ol class="play-review-list">
      <li v-for="detail in result.details" :key="detail.question_id" class="play-review-card">
        <div class="flex items-start justify-between gap-3">
          <h3>{{ questions.find(question => question.id === detail.question_id)?.text ?? 'Вопрос недоступен' }}</h3>
          <a v-if="detail.deezer_track" class="button button-secondary icon-button shrink-0"
            :href="`https://www.deezer.com/track/${detail.deezer_track.id}`" target="_blank" rel="noopener noreferrer"
            :aria-label="`Открыть в Deezer: ${detail.deezer_track.artist} — ${detail.deezer_track.title}`" title="Открыть в Deezer">
            <!-- Deezer brand icon from Simple Icons (https://simpleicons.org/). -->
            <svg viewBox="0 0 24 24" width="18" height="18" fill="#A238FF" aria-hidden="true">
              <path d="M.693 10.024c.381 0 .693-1.256.693-2.807 0-1.55-.312-2.807-.693-2.807C.312 4.41 0 5.666 0 7.217s.312 2.808.693 2.808ZM21.038 1.56c-.364 0-.684.805-.91 2.096C19.765 1.446 19.184 0 18.526 0c-.78 0-1.464 2.036-1.784 5-.312-2.158-.788-3.536-1.325-3.536-.745 0-1.386 2.704-1.62 6.472-.442-1.932-1.083-3.145-1.793-3.145s-1.35 1.213-1.793 3.145c-.242-3.76-.874-6.463-1.628-6.463-.537 0-1.013 1.378-1.325 3.535C6.938 2.036 6.262 0 5.474 0c-.658 0-1.247 1.447-1.602 3.665-.217-1.291-.546-2.105-.91-2.105-.675 0-1.221 2.807-1.221 6.272 0 3.466.546 6.273 1.221 6.273.277 0 .537-.476.736-1.273.32 2.928.996 4.938 1.776 4.938.606 0 1.143-1.204 1.507-3.11.251 3.622.875 6.195 1.602 6.195.46 0 .875-1.023 1.187-2.677C10.142 21.6 11 24 12.004 24c1.005 0 1.863-2.4 2.235-5.822.312 1.654.727 2.677 1.186 2.677.728 0 1.352-2.573 1.603-6.195.364 1.906.9 3.11 1.507 3.11.78 0 1.455-2.01 1.775-4.938.208.797.46 1.273.737 1.273.675 0 1.22-2.807 1.22-6.273-.008-3.457-.553-6.272-1.23-6.272ZM23.307 10.024c.381 0 .693-1.256.693-2.807 0-1.55-.312-2.807-.693-2.807-.381 0-.693 1.256-.693 2.807s.312 2.808.693 2.808Z" />
            </svg>
          </a>
        </div>
        <template v-if="'answer_text' in detail">
          <p :class="detail.is_correct ? 'play-answer-correct' : 'play-answer-incorrect'">
            {{ detail.skipped ? 'Ответ пропущен.' : detail.answer_text === null ? 'Время вышло — ответ не отправлен.' : `Ваш ответ: ${detail.answer_text}` }}
            <span v-if="detail.answer_text !== null" class="sr-only">{{ detail.is_correct ? 'Засчитан.' : 'Не засчитан.' }}</span>
          </p>
          <p class="play-correct-answer">Исполнитель: {{ detail.correct_artist }}</p>
          <p v-if="detail.song_title" class="play-correct-answer">Песня: {{ detail.song_title }}</p>
        </template>
        <template v-else>
          <p :class="detail.is_correct ? 'play-answer-correct' : 'play-answer-incorrect'">
            {{ detail.skipped ? 'Ответ пропущен.' : detail.chosen_option_id === null ? 'Время вышло — ответ не выбран.' : `Ваш ответ: ${optionText(detail.question_id, detail.chosen_option_id)}` }}
          </p>
          <p v-if="!detail.is_correct" class="play-correct-answer">
            Правильный ответ: {{ optionText(detail.question_id, detail.correct_option_id) }}
          </p>
        </template>
        <p v-if="'duration_ms' in detail">Время: {{ (detail.duration_ms / 1000).toFixed(3) }} с</p>
      </li>
    </ol>
    <div class="editor-actions">
      <template v-if="!guest">
        <RouterLink :to="{ name: isOwner ? 'quizzes' : 'quiz-catalog', query: route.query }" class="button button-primary">К списку квизов</RouterLink>
        <RouterLink v-if="isOwner" :to="{ name: 'quiz-attempts', params: { id: quizId }, query: route.query }" class="button button-secondary">История прохождений</RouterLink>
        <RouterLink v-else :to="{ name: 'my-attempts' }" class="button button-secondary">Мои прохождения</RouterLink>
      </template>
      <button v-if="ranked || guest" type="button" :class="['button', guest ? 'button-primary' : 'button-secondary']"
        @click="$emit('practice')">Пройти ещё раз</button>
    </div>
  </div>
</template>
