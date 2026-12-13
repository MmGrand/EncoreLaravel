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
        <h3>{{ questions.find(question => question.id === detail.question_id)?.text ?? 'Вопрос недоступен' }}</h3>
        <template v-if="'answer_text' in detail">
          <p :class="detail.is_correct ? 'play-answer-correct' : 'play-answer-incorrect'">
            {{ detail.answer_text === null ? 'Время вышло — ответ не отправлен.' : `Ваш ответ: ${detail.answer_text}` }}
            <span v-if="detail.answer_text !== null" class="sr-only">{{ detail.is_correct ? 'Засчитан.' : 'Не засчитан.' }}</span>
          </p>
          <p class="play-correct-answer">Исполнитель: {{ detail.correct_artist }}</p>
          <p v-if="detail.song_title" class="play-correct-answer">Песня: {{ detail.song_title }}</p>
        </template>
        <template v-else>
          <p :class="detail.is_correct ? 'play-answer-correct' : 'play-answer-incorrect'">
            {{ detail.chosen_option_id === null ? 'Время вышло — ответ не выбран.' : `Ваш ответ: ${optionText(detail.question_id, detail.chosen_option_id)}` }}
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
