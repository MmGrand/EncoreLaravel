<script setup lang="ts">
defineProps<{
  label: string
  attempts: ReadonlyArray<{
    id: number
    score: number
    total: number
    created_at: string
    quiz_id?: number
    quiz_title?: string
    result_available?: boolean
    user_name?: string | null
  }>
  showQuiz?: boolean
  showPlayer?: boolean
  linkToQuizHistory?: boolean
  linkToResult?: boolean
}>()

const dateFormat = new Intl.DateTimeFormat('ru-RU', { dateStyle: 'medium', timeStyle: 'short' })
</script>

<template>
  <table role="table" :aria-label="label" class="block w-full text-sm sm:table sm:table-fixed">
    <thead role="rowgroup" class="sr-only text-left sm:not-sr-only sm:table-header-group">
      <tr role="row" class="muted">
        <th v-if="showQuiz" role="columnheader" scope="col" class="px-3 pb-3 font-semibold">Квиз</th>
        <th v-if="showPlayer" role="columnheader" scope="col" class="px-3 pb-3 font-semibold" :class="{ 'sm:w-1/5': showQuiz }">Игрок</th>
        <th role="columnheader" scope="col" class="w-28 px-3 pb-3 font-semibold">Результат</th>
        <th role="columnheader" scope="col" class="w-40 px-3 pb-3 font-semibold">Дата</th>
      </tr>
    </thead>
    <tbody role="rowgroup" class="grid gap-3 sm:table-row-group">
      <tr v-for="attempt in attempts" :key="attempt.id" role="row"
        class="grid gap-2 rounded-xl border border-(--border) px-3 py-3 sm:table-row sm:rounded-none sm:border-0 sm:border-t">
        <td v-if="showQuiz" role="cell" class="wrap-anywhere font-semibold sm:px-3 sm:py-3">
          <RouterLink v-if="linkToQuizHistory && attempt.quiz_id !== undefined" class="text-link"
            :to="{ name: 'quiz-attempts', params: { id: attempt.quiz_id } }">
            {{ attempt.quiz_title }}
          </RouterLink>
          <RouterLink v-else-if="linkToResult && attempt.quiz_id !== undefined && attempt.result_available !== false" class="text-link"
            :to="{ name: 'quiz-play', params: { id: attempt.quiz_id } }">{{ attempt.quiz_title }}</RouterLink>
          <template v-else>{{ attempt.quiz_title }}</template>
        </td>
        <td v-if="showPlayer" role="cell" class="wrap-anywhere sm:px-3 sm:py-3">
          <span v-if="showQuiz" aria-hidden="true" class="muted mr-2 sm:hidden">Игрок</span>
          {{ attempt.user_name ?? 'Пользователь не указан' }}
        </td>
        <td role="cell" class="font-semibold tabular-nums sm:px-3 sm:py-3">
          <span aria-hidden="true" class="muted mr-2 font-normal sm:hidden">Результат</span>
          <span>{{ attempt.score }} из {{ attempt.total }}</span>
        </td>
        <td role="cell" class="muted sm:px-3 sm:py-3">
          <span aria-hidden="true" class="mr-2 sm:hidden">Дата</span>
          <time :datetime="attempt.created_at">{{ dateFormat.format(new Date(attempt.created_at)) }}</time>
        </td>
      </tr>
    </tbody>
  </table>
</template>
