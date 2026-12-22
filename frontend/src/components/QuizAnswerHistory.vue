<script setup lang="ts">
import { computed } from 'vue'
import type { PlayedAnswer } from '../stores/quiz'
import { formatAnswerTime } from '../lib/quizTime'

const props = defineProps<{ history: PlayedAnswer[] }>()
const correctCount = computed(() => props.history.filter(({ answer }) => answer.is_correct).length)

function correctAnswer({ question, answer }: PlayedAnswer): string {
  if ('correct_artist' in answer) return answer.correct_artist
  return question.options.find(option => option.id === answer.correct_option_id)?.text ?? 'Вариант недоступен'
}

function chosenAnswer({ question, answer }: PlayedAnswer): string | null {
  if ('answer_text' in answer) return answer.answer_text
  return question.options.find(option => option.id === answer.chosen_option_id)?.text ?? null
}

function status(entry: PlayedAnswer): string {
  if (entry.answer.is_correct) return 'Верно'
  if (entry.answer.skipped) return 'Пропущен'
  return chosenAnswer(entry) === null ? 'Время вышло' : 'Неверно'
}
</script>

<template>
  <section v-if="history.length" class="panel grid gap-3" aria-label="Ваши ответы">
    <div class="flex items-center justify-between gap-3">
      <h2 class="section-title">Ваши ответы</h2>
      <span class="muted text-sm tabular-nums" aria-label="Правильных ответов">{{ correctCount }}/{{ history.length }}</span>
    </div>
    <ol class="grid gap-2" role="list">
      <li v-for="entry in [...history].reverse()" :key="entry.question.id" class="flex items-start gap-3 rounded-xl bg-(--surface-raised) p-3">
        <span class="grid size-9 shrink-0 place-items-center rounded-full font-bold"
          :class="entry.answer.is_correct ? 'bg-(--success)/15 text-(--success)' : 'bg-(--danger)/15 text-(--danger)'" aria-hidden="true">{{ entry.answer.is_correct ? '✓' : entry.answer.skipped ? '–' : '×' }}</span>
        <div class="min-w-0 flex-1 wrap-anywhere">
          <p class="muted text-xs">{{ entry.question.text }}</p>
          <p class="font-bold">{{ correctAnswer(entry) }}</p>
          <p v-if="!entry.answer.is_correct && chosenAnswer(entry) !== null" class="muted text-xs">Ваш ответ: {{ chosenAnswer(entry) }}</p>
        </div>
        <div class="shrink-0 text-right text-xs">
          <p :class="entry.answer.is_correct ? 'text-(--success)' : 'text-(--danger)'">{{ status(entry) }}</p>
          <p v-if="entry.answer.duration_ms !== undefined" class="muted tabular-nums">{{ formatAnswerTime(entry.answer.duration_ms) }}</p>
        </div>
      </li>
    </ol>
  </section>
</template>
