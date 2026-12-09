<script setup lang="ts">
import { ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import Breadcrumbs from '../components/Breadcrumbs.vue'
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
  <section class="page-stack">
    <div class="page-heading">
      <div>
        <Breadcrumbs :items="[{ label: 'Турнирная таблица' }]" />
        <h1 class="page-title">{{ leaderboard?.meta.quiz_title ?? 'Турнирная таблица' }}</h1>
        <p class="page-description">Сначала сравниваются правильные ответы, затем время. При равенстве результатов место общее.</p>
      </div>
    </div>
    <p v-if="loading" role="status" class="panel muted">Загрузка таблицы…</p>
    <div v-else-if="error" class="panel">
      <p role="alert" class="notice notice-error">{{ error }}</p>
      <button type="button" class="button button-secondary" @click="load">Попробовать ещё раз</button>
    </div>
    <template v-else-if="leaderboard">
      <p v-if="leaderboard.data.length === 0" class="panel muted">Пока нет рейтинговых результатов.</p>
      <ol v-else class="page-stack">
        <li v-for="entry in leaderboard.data" :key="entry.id" class="panel">
          <p class="eyebrow">Место {{ entry.place }} ·
            <RouterLink v-if="entry.profile_id" :to="{ name: 'player-profile', params: { id: entry.profile_id } }"
              class="text-link underline">{{ entry.user_name }}</RouterLink>
            <template v-else>{{ entry.user_name }}</template>
          </p>
          <p class="section-title">Правильных ответов: {{ entry.score }} из {{ entry.total }}</p>
          <p>Время: {{ (entry.duration_ms / 1000).toFixed(3) }} с</p>
        </li>
      </ol>
      <nav v-if="leaderboard.meta.last_page > 1" aria-label="Страницы рейтинга" class="editor-actions">
        <button type="button" class="button button-secondary" :disabled="page <= 1" @click="changePage(page - 1)">Назад</button>
        <span>Страница {{ leaderboard.meta.current_page }} из {{ leaderboard.meta.last_page }}</span>
        <button type="button" class="button button-secondary" :disabled="page >= leaderboard.meta.last_page" @click="changePage(page + 1)">Далее</button>
      </nav>
    </template>
  </section>
</template>
