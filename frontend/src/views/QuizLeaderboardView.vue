<script setup lang="ts">
import { ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import Breadcrumbs from '../components/Breadcrumbs.vue'
import ProfileAvatar from '../components/ProfileAvatar.vue'
import { formatAnswerTime } from '../lib/quizTime'
import { useQuizStore, type LeaderboardPage } from '../stores/quiz'

const route = useRoute()
const store = useQuizStore()
const leaderboard = ref<LeaderboardPage | null>(null)
const page = ref(1)
const loading = ref(false)
const error = ref('')
let generation = 0

async function load(): Promise<void> {
  const current = ++generation
  const id = Number(route.params.id)
  error.value = ''
  if (!Number.isSafeInteger(id) || id < 1) {
    error.value = 'Некорректный адрес квиза.'
    loading.value = false
    return
  }
  loading.value = true
  try {
    const result = await store.loadLeaderboard(id, page.value)
    if (current === generation) leaderboard.value = result
  } catch {
    if (current === generation) error.value = 'Не удалось загрузить турнирную таблицу.'
  } finally {
    if (current === generation) loading.value = false
  }
}

watch(() => route.params.id, () => {
  page.value = 1
  leaderboard.value = null
  void load()
}, { immediate: true })

function changePage(value: number): void {
  page.value = value
  void load()
}
</script>

<template>
  <section class="page-stack mx-auto w-full max-w-3xl">
    <div class="page-heading">
      <div>
        <Breadcrumbs :items="[{ label: 'Турнирная таблица' }]" />
        <h1 class="page-title">{{ leaderboard?.meta.quiz_title ?? 'Турнирная таблица' }}</h1>
        <p class="page-description">Сначала сравнивается число правильных ответов, затем среднее время правильного ответа. При равенстве результатов место общее.</p>
      </div>
    </div>
    <p v-if="loading" role="status" class="panel muted">Загрузка таблицы…</p>
    <div v-else-if="error" class="panel">
      <p role="alert" class="notice notice-error">{{ error }}</p>
      <button type="button" class="button button-secondary" @click="load">Попробовать ещё раз</button>
    </div>
    <template v-else-if="leaderboard">
      <p v-if="leaderboard.data.length === 0" class="panel muted">Пока нет рейтинговых результатов.</p>
      <div v-else class="panel leaderboard-panel space-y-4">
        <div class="flex flex-wrap items-baseline justify-between gap-2">
          <h2 class="section-title">Турнирная таблица</h2>
          <p class="muted text-sm">Участников: {{ leaderboard.meta.total }}</p>
        </div>
        <div class="leaderboard-row muted text-xs font-semibold px-3" aria-hidden="true">
          <span>Место / Игрок</span>
          <div class="leaderboard-stats text-right"><span class="leaderboard-desktop-label">Ответы</span><span class="leaderboard-desktop-label">Ср. время</span><span class="leaderboard-mobile-label">Результат</span></div>
        </div>
        <ol class="grid gap-2" role="list">
          <li v-for="entry in leaderboard.data" :key="entry.id" class="leaderboard-row rounded-2xl p-3"
            :class="entry.is_current_user ? 'bg-(--accent)/12 ring-1 ring-(--accent)/45' : 'bg-(--surface-raised)'">
            <div class="flex min-w-0 items-center gap-2 sm:gap-3">
              <span class="rank-badge" :class="`rank-${entry.place}`" :aria-label="`Место ${entry.place}`">{{ entry.place }}</span>
              <ProfileAvatar :avatar-key="entry.avatar_key" class="w-9 sm:w-12" />
              <div class="min-w-0 wrap-anywhere">
                <RouterLink v-if="entry.profile_id" :to="{ name: 'profile', params: { id: entry.profile_id } }" class="font-bold hover:text-(--accent) hover:underline">{{ entry.user_name }}</RouterLink>
                <span v-else class="font-bold">{{ entry.user_name }}</span>
                <p v-if="entry.is_current_user" class="text-xs font-semibold text-(--accent)">Вы</p>
              </div>
            </div>
            <div class="leaderboard-stats">
              <p class="text-right font-bold tabular-nums" :aria-label="`Правильных ответов: ${entry.score} из ${entry.total}`">{{ entry.score }}<span class="muted text-xs">/{{ entry.total }}</span></p>
              <p class="text-right text-sm tabular-nums muted" :aria-label="`Среднее время правильного ответа: ${entry.average_duration_ms === null ? 'нет данных' : formatAnswerTime(entry.average_duration_ms)}`">{{ formatAnswerTime(entry.average_duration_ms) }}</p>
            </div>
          </li>
        </ol>
      </div>
      <nav v-if="leaderboard.meta.last_page > 1" aria-label="Страницы рейтинга" class="editor-actions">
        <button type="button" class="button button-secondary" :disabled="page <= 1" @click="changePage(page - 1)">Назад</button>
        <span>Страница {{ leaderboard.meta.current_page }} из {{ leaderboard.meta.last_page }}</span>
        <button type="button" class="button button-secondary" :disabled="page >= leaderboard.meta.last_page" @click="changePage(page + 1)">Далее</button>
      </nav>
    </template>
  </section>
</template>

<style scoped src="./QuizLeaderboardView.css"></style>
