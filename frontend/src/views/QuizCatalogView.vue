<script setup lang="ts">
import { onBeforeUnmount, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import Breadcrumbs from '../components/Breadcrumbs.vue'
import { useQuizStore, type QuizListPage, type QuizSort } from '../stores/quiz'

const store = useQuizStore()
const route = useRoute()
const router = useRouter()
const loading = ref(true)
const error = ref('')
const search = ref('')
const sort = ref<QuizSort>('newest')
const page = ref(1)
const result = ref<QuizListPage | null>(null)
const sortOptions: QuizSort[] = ['newest', 'oldest', 'title_asc', 'title_desc']
const sortLabels: Record<QuizSort, string> = {
  newest: 'Сначала новые',
  oldest: 'Сначала старые',
  title_asc: 'Название А–Я',
  title_desc: 'Название Я–А',
}
let generation = 0
let searchTimer: ReturnType<typeof setTimeout> | undefined

async function load(): Promise<void> {
  const currentGeneration = ++generation
  loading.value = true
  error.value = ''
  try {
    const response = await store.loadCatalog(search.value.trim(), sort.value, page.value)
    if (generation !== currentGeneration) return
    if (page.value > response.meta.last_page) {
      await router.replace({ query: { ...route.query, page: String(response.meta.last_page) } })
      return
    }
    result.value = response
  } catch {
    if (generation === currentGeneration) error.value = 'Не удалось загрузить каталог. Попробуйте ещё раз.'
  } finally {
    if (generation === currentGeneration) loading.value = false
  }
}

watch(() => route.query, (query) => {
  clearTimeout(searchTimer)
  search.value = typeof query.search === 'string' ? query.search.slice(0, 255) : ''
  sort.value = sortOptions.find((value) => value === query.sort) ?? 'newest'
  const requestedPage = Number(query.page)
  page.value = Number.isSafeInteger(requestedPage) && requestedPage > 0 ? requestedPage : 1
  void load()
}, { immediate: true })

function updateQuery(nextPage: number): void {
  clearTimeout(searchTimer)
  const query = {
    search: search.value.trim() || undefined,
    sort: sort.value,
    page: String(nextPage),
  }
  if (route.query.search === query.search && route.query.sort === query.sort && route.query.page === query.page) {
    void load()
  } else {
    void router.replace({ query })
  }
}

function scheduleSearch(): void {
  generation++
  loading.value = true
  clearTimeout(searchTimer)
  searchTimer = setTimeout(() => updateQuery(1), 300)
}

function updateSort(value: string): void {
  sort.value = sortOptions.find((option) => option === value) ?? 'newest'
  updateQuery(1)
}

onBeforeUnmount(() => {
  generation++
  clearTimeout(searchTimer)
})
</script>

<template>
  <section class="page-stack">
    <div class="page-heading">
      <div>
        <Breadcrumbs :items="[{ label: 'Каталог' }]" />
        <h1 class="page-title">Каталог квизов</h1>
        <p class="page-description">Выбирайте опубликованный квиз и проверьте, узнаете ли вы музыку.</p>
      </div>
      <RouterLink :to="{ name: 'quizzes' }" class="button button-secondary">Мои квизы</RouterLink>
    </div>
    <div class="panel editor-actions">
      <label class="field grow">
        Поиск по названию
        <input v-model="search" class="input" type="search" maxlength="255" @input="scheduleSearch">
      </label>
      <label class="field grow">
        Сортировка
        <select class="input" :value="sort" @change="updateSort(($event.target as HTMLSelectElement).value)">
          <option v-for="option in sortOptions" :key="option" :value="option">{{ sortLabels[option] }}</option>
        </select>
      </label>
    </div>
    <div v-if="error" role="alert" class="notice notice-error">
      {{ error }}
      <button type="button" class="text-link" @click="load">Повторить</button>
    </div>
    <p v-if="loading" role="status" class="panel muted">Загрузка каталога…</p>
    <div v-else-if="!error && result && !result.data.length" class="panel">
      <p class="muted">{{ search.trim() ? 'По вашему запросу квизы не найдены.' : 'Опубликованных квизов пока нет.' }}</p>
    </div>
    <ul v-else-if="!error && result" class="quiz-grid">
      <li v-for="quiz in result.data" :key="quiz.id" class="panel quiz-card">
        <div>
          <p class="eyebrow">Квиз · автор
            <RouterLink v-if="quiz.creator_profile_id" :to="{ name: 'profile', params: { id: quiz.creator_profile_id } }"
              class="text-link underline">{{ quiz.creator_name }}</RouterLink>
            <template v-else>{{ quiz.creator_name ?? 'Encore' }}</template>
          </p>
          <h2 class="section-title mt-3">{{ quiz.title }}</h2>
          <p v-if="quiz.description" class="muted mt-2 text-sm leading-6">{{ quiz.description }}</p>
        </div>
        <div class="quiz-card-actions">
          <RouterLink :to="{ name: quiz.publication_mode === 'guest' ? 'quiz-guest-play' : 'quiz-play', params: { id: quiz.id } }"
            class="button button-primary">{{ quiz.has_result && quiz.publication_mode !== 'guest' ? 'Мой результат' : 'Пройти' }}</RouterLink>
          <span v-if="quiz.publication_mode === 'guest'" class="muted text-sm">Гостевой квиз</span>
          <RouterLink v-else :to="{ name: 'quiz-leaderboard', params: { id: quiz.id } }" class="text-link">Турнирная таблица</RouterLink>
        </div>
      </li>
    </ul>
    <nav v-if="!loading && !error && result && result.meta.last_page > 1"
      aria-label="Страницы каталога" class="editor-actions">
      <button type="button" class="button button-secondary" :disabled="page <= 1" @click="updateQuery(page - 1)">Назад</button>
      <span>Страница {{ result.meta.current_page }} из {{ result.meta.last_page }}</span>
      <button type="button" class="button button-secondary" :disabled="page >= result.meta.last_page" @click="updateQuery(page + 1)">Далее</button>
    </nav>
  </section>
</template>
