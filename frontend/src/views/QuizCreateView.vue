<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { isAxiosError } from 'axios'
import { api } from '../lib/api'
import { DAILY_QUIZ_QUESTION_COUNT } from '../stores/quiz'

const route = useRoute()
const router = useRouter()
type Day = { date: string; status: 'free' | 'taken' | 'scheduled' | 'mine'; quiz_id: number | null }
const calendar = ref<{ days: Day[]; completed: number; eligible: boolean }>()
const choosing = ref(route.query.calendar === '1' || !!route.query.draft)
const pending = ref(false)
const error = ref('')
const labels = { free: 'Свободно', taken: 'Занято', scheduled: 'Назначено', mine: 'Ваша бронь' }
const monthFormat = new Intl.DateTimeFormat('ru', { month: 'long', year: 'numeric', timeZone: 'UTC' })
const week = ['Пн', 'Вт', 'Ср', 'Чт', 'Пт', 'Сб', 'Вс']
const months = computed(() => {
  const groups = new Map<string, Day[]>()
  for (const day of calendar.value?.days ?? []) {
    const month = monthFormat.format(new Date(day.date))
    if (!groups.has(month)) groups.set(month, [])
    groups.get(month)!.push(day)
  }
  return Array.from(groups, ([label, days]) => ({
    label, days, firstColumn: (new Date(days[0]!.date).getUTCDay() + 6) % 7 + 1,
  }))
})

async function load(clearError = true) {
  if (clearError) error.value = ''
  choosing.value = true
  try {
    calendar.value = (await api.get('/daily-quizzes/calendar')).data
  } catch {
    error.value = 'Не удалось загрузить календарь.'
  }
}
async function select(day: Day) {
  if (pending.value) return
  pending.value = true
  error.value = ''
  try {
    const { data } = await api.post('/daily-quizzes/reservations', { date: day.date, quiz_id: route.query.draft || undefined })
    await router.push({ name: 'quiz-edit', params: { id: data.quiz_id } })
  } catch (caught) {
    error.value = isAxiosError(caught) && caught.response?.data?.message || 'Не удалось забронировать дату.'
    await load(false)
  } finally { pending.value = false }
}
onMounted(() => { if (choosing.value) void load() })
</script>

<template>
  <section class="page-stack">
    <h1 class="page-title">{{ choosing ? 'Календарь выпусков' : 'Создать квиз' }}</h1>
    <div v-if="!choosing" class="grid gap-4 sm:grid-cols-2">
      <RouterLink class="panel quiz-card" :to="{ name: 'quiz-friends' }"><h2 class="section-title">Для друзей</h2><p>10 вопросов для игры по ссылке или из каталога. Доступно без аккаунта.</p></RouterLink>
      <button class="panel quiz-card text-left" @click="load()"><span class="section-title">Рейтинговый на дату</span><span>{{ DAILY_QUIZ_QUESTION_COUNT }} вопросов. Выберите день, когда ваш квиз появится на главной.</span></button>
    </div>
    <p v-if="error" class="notice notice-error" role="alert">{{ error }} <button class="text-link" @click="load()">Обновить</button></p>
    <template v-if="choosing && calendar">
      <p>{{ calendar.eligible ? 'Выберите дату выпуска. Бронь действует 24 часа или до начала выбранного дня по Москве.' : `Пройдено ${calendar.completed} из 7 авторских квизов дня. После седьмого откроется выбор даты.` }}</p>
      <div class="grid items-start gap-4 lg:grid-cols-2">
        <section v-for="month in months" :key="month.label" class="panel space-y-3">
          <h2 class="section-title capitalize">{{ month.label }}</h2>
          <div class="grid grid-cols-7 gap-1 text-center">
            <span v-for="weekday in week" :key="weekday" class="muted text-xs">{{ weekday }}</span>
            <button v-for="(day, index) in month.days" :key="day.date"
              :style="{ gridColumnStart: index === 0 ? month.firstColumn : undefined }"
              :aria-label="day.date + ' · ' + labels[day.status]" :title="labels[day.status]"
              class="min-h-11 rounded-lg border border-current text-sm font-bold"
              :class="day.status === 'mine' ? 'bg-[var(--surface-input)]' : day.status === 'free' ? 'text-[var(--accent)]' : 'opacity-45 line-through'"
              :disabled="pending || !calendar.eligible || (day.status !== 'free' && !(day.status === 'mine' && (!route.query.draft || Number(route.query.draft) === day.quiz_id)))"
              @click="select(day)">{{ Number(day.date.slice(-2)) }}<span v-if="day.status === 'mine'"> ✓</span></button>
          </div>
        </section>
      </div>
      <p class="muted text-sm">Зачёркнутые даты заняты. Галочкой отмечена ваша бронь.</p>
    </template>
    <p v-else-if="choosing && !error" role="status">Загружаем календарь…</p>
  </section>
</template>
