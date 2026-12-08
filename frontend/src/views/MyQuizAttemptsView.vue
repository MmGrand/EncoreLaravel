<script setup lang="ts">
import { nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import Breadcrumbs from '../components/Breadcrumbs.vue'
import { useQuizStore, type MyQuizAttemptPage, type QuizStatistics } from '../stores/quiz'

type HistoryTab = 'player' | 'creator'

const route = useRoute()
const router = useRouter()
const store = useQuizStore()
const history = ref<MyQuizAttemptPage | null>(null)
const statistics = ref<QuizStatistics | null>(null)
const activeTab = ref<HistoryTab>('player')
const playerTab = ref<HTMLButtonElement | null>(null)
const creatorTab = ref<HTMLButtonElement | null>(null)
const loading = ref(false)
const error = ref('')
const statisticsLoading = ref(false)
const statisticsError = ref('')
const page = ref(1)
let generation = 0
let statisticsGeneration = 0

async function load(): Promise<void> {
  const currentGeneration = ++generation
  history.value = null
  error.value = ''
  const requestedPage = Number(route.query.page)
  page.value = Number.isSafeInteger(requestedPage) && requestedPage > 0 ? requestedPage : 1
  loading.value = true
  try {
    const result = await store.loadMyAttempts(page.value)
    if (generation !== currentGeneration) return
    history.value = result
  } catch {
    if (generation === currentGeneration) error.value = 'Не удалось загрузить ваши прохождения.'
  } finally {
    if (generation === currentGeneration) loading.value = false
  }
}

async function loadQuizAttempts(): Promise<void> {
  const currentGeneration = ++statisticsGeneration
  statisticsLoading.value = true
  statisticsError.value = ''
  try {
    const result = await store.loadStatistics()
    if (statisticsGeneration === currentGeneration) statistics.value = result
  } catch {
    if (statisticsGeneration === currentGeneration) {
      statisticsError.value = 'Не удалось загрузить прохождения ваших квизов.'
    }
  } finally {
    if (statisticsGeneration === currentGeneration) statisticsLoading.value = false
  }
}

watch(() => route.query.page, () => { void load() }, { immediate: true })
onMounted(() => { void loadQuizAttempts() })
onBeforeUnmount(() => {
  generation++
  statisticsGeneration++
})

function formatDate(value: string): string {
  return new Intl.DateTimeFormat('ru-RU', { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(value))
}

function changePage(nextPage: number): void {
  void router.replace({ query: { page: String(nextPage) } })
}

function handleTabKeydown(event: KeyboardEvent, currentTab: HistoryTab): void {
  let nextTab: HistoryTab | null = null
  if (event.key === 'ArrowRight') nextTab = currentTab === 'player' ? 'creator' : 'player'
  if (event.key === 'ArrowLeft') nextTab = currentTab === 'player' ? 'creator' : 'player'
  if (event.key === 'Home') nextTab = 'player'
  if (event.key === 'End') nextTab = 'creator'
  if (!nextTab) return

  event.preventDefault()
  activeTab.value = nextTab
  void nextTick(() => (nextTab === 'player' ? playerTab.value : creatorTab.value)?.focus())
}
</script>

<template>
  <section class="page-stack">
    <div class="page-heading">
      <div>
        <Breadcrumbs :items="[{ label: 'Кабинет', to: '/' }, { label: 'История прохождений' }]" />
        <h1 class="page-title">История прохождений</h1>
        <p class="page-description">Ваши прохождения и прохождения игроков по вашим квизам.</p>
      </div>
      <RouterLink :to="{ name: 'quiz-catalog' }" class="button button-secondary">К каталогу</RouterLink>
    </div>

    <div class="results-tabs" role="tablist" aria-label="История прохождений">
      <button
        id="player-attempts-tab"
        ref="playerTab"
        type="button"
        role="tab"
        aria-controls="player-attempts-panel"
        :aria-selected="activeTab === 'player'"
        :tabindex="activeTab === 'player' ? 0 : -1"
        class="results-tab"
        @click="activeTab = 'player'"
        @keydown="handleTabKeydown($event, 'player')"
      >
        Мои прохождения
      </button>
      <button
        id="creator-attempts-tab"
        ref="creatorTab"
        type="button"
        role="tab"
        aria-controls="creator-attempts-panel"
        :aria-selected="activeTab === 'creator'"
        :tabindex="activeTab === 'creator' ? 0 : -1"
        class="results-tab"
        @click="activeTab = 'creator'"
        @keydown="handleTabKeydown($event, 'creator')"
      >
        Прохождения моих квизов
      </button>
    </div>

    <section
      v-show="activeTab === 'player'"
      id="player-attempts-panel"
      role="tabpanel"
      aria-labelledby="player-attempts-tab"
      tabindex="0"
      class="page-stack"
    >
      <p v-if="loading" role="status" class="panel muted">Загрузка прохождений…</p>
      <div v-else-if="error" class="panel">
        <p role="alert" class="notice notice-error">{{ error }}</p>
        <button type="button" class="button button-secondary mt-5" @click="load">Попробовать ещё раз</button>
      </div>
      <template v-else-if="history">
        <div v-if="history.data.length === 0" class="panel">
          <p class="muted">Завершённых прохождений пока нет.</p>
          <RouterLink :to="{ name: 'quiz-catalog' }" class="text-link mt-4 inline-block">Перейти в каталог</RouterLink>
        </div>
        <ol v-else class="page-stack">
          <li v-for="attempt in history.data" :key="attempt.id" class="panel">
            <p class="eyebrow">{{ attempt.quiz_title }}</p>
            <p class="section-title mt-3">Правильных ответов: {{ attempt.score }} из {{ attempt.total }}</p>
            <time :datetime="attempt.created_at" class="muted mt-2 block text-sm">{{ formatDate(attempt.created_at) }}</time>
          </li>
        </ol>
        <nav v-if="history.meta.last_page > 1" aria-label="Страницы прохождений" class="editor-actions">
          <button type="button" class="button button-secondary" :disabled="page <= 1"
            @click="changePage(page - 1)">Назад</button>
          <span>Страница {{ history.meta.current_page }} из {{ history.meta.last_page }}</span>
          <button type="button" class="button button-secondary" :disabled="page >= history.meta.last_page"
            @click="changePage(page + 1)">Далее</button>
        </nav>
      </template>
    </section>

    <section
      v-show="activeTab === 'creator'"
      id="creator-attempts-panel"
      role="tabpanel"
      aria-labelledby="creator-attempts-tab"
      tabindex="0"
      class="panel page-stack"
    >
      <p v-if="statisticsLoading" role="status" class="muted">Загрузка прохождений…</p>
      <div v-else-if="statisticsError" role="alert" class="notice notice-error">
        {{ statisticsError }}
        <button type="button" class="text-link" @click="loadQuizAttempts">Повторить</button>
      </div>
      <p v-else-if="statistics && statistics.recent_attempts.length === 0" class="muted">
        Завершённых прохождений ваших квизов пока нет.
      </p>
      <ul v-else-if="statistics">
        <li v-for="attempt in statistics.recent_attempts" :key="attempt.id" class="dashboard-attempt">
          <RouterLink :to="{ name: 'quiz-attempts', params: { id: attempt.quiz_id } }" class="text-link">
            {{ attempt.quiz_title }}
          </RouterLink>
          <p>{{ attempt.user_name ?? 'Пользователь не указан' }}</p>
          <p class="muted">{{ attempt.score }} из {{ attempt.total }} · <time :datetime="attempt.created_at">{{ formatDate(attempt.created_at) }}</time></p>
        </li>
      </ul>
    </section>
  </section>
</template>
