<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import ConfirmDialog from '../components/ConfirmDialog.vue'
import Breadcrumbs from '../components/Breadcrumbs.vue'
import { useConfirm } from '../lib/confirm'
import { useQuizStore, type QuizListPage, type QuizSort, type QuizSummary } from '../stores/quiz'

const store = useQuizStore()
const route = useRoute()
const router = useRouter()
const loading = ref(true)
const deleting = ref<number | null>(null)
const publishing = ref<number | null>(null)
const shareFeedback = ref<{ quizId: number; message: string } | null>(null)
const error = ref('')
const search = ref('')
const sort = ref<QuizSort>('newest')
const sortLabels: Record<QuizSort, string> = {
  newest: 'Сначала новые',
  oldest: 'Сначала старые',
  title_asc: 'Название А–Я',
  title_desc: 'Название Я–А',
}
const sortOptions: QuizSort[] = ['newest', 'oldest', 'title_asc', 'title_desc']
const sortDetails = ref<HTMLDetailsElement | null>(null)
const sortTrigger = ref<HTMLElement | null>(null)
const page = ref(1)
const result = ref<QuizListPage | null>(null)
const { message: confirmMessage, requestConfirmation, finish: finishConfirm } = useConfirm()
let generation = 0
let searchTimer: ReturnType<typeof setTimeout> | undefined

async function load(): Promise<void> {
  const currentGeneration = ++generation
  loading.value = true
  error.value = ''
  try {
    const response = await store.loadList(search.value.trim(), sort.value, page.value)
    if (generation !== currentGeneration) return
    if (page.value > response.meta.last_page) {
      await router.replace({ query: { ...route.query, page: String(response.meta.last_page) } })
      return
    }
    result.value = response
    store.quizzes = response.data
  } catch {
    if (generation === currentGeneration) error.value = 'Не удалось загрузить список квизов. Попробуйте ещё раз.'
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
  const nextSearch = search.value.trim()
  const query = { search: nextSearch || undefined, sort: sort.value, page: String(nextPage) }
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

function closeSort(restoreFocus = false): void {
  if (!sortDetails.value?.open) return
  sortDetails.value.open = false
  if (restoreFocus) sortTrigger.value?.focus()
}

function selectSort(value: QuizSort): void {
  sort.value = value
  closeSort(true)
  updateQuery(1)
}

function onSortFocusOut(event: FocusEvent): void {
  if (!(event.relatedTarget instanceof Node) || !sortDetails.value?.contains(event.relatedTarget)) closeSort()
}

function onOutsidePointerDown(event: PointerEvent): void {
  if (event.target instanceof Node && !sortDetails.value?.contains(event.target)) closeSort()
}

onMounted(() => document.addEventListener('pointerdown', onOutsidePointerDown))
onBeforeUnmount(() => {
  generation++
  clearTimeout(searchTimer)
  document.removeEventListener('pointerdown', onOutsidePointerDown)
})

async function remove(id: number): Promise<void> {
  if (!await requestConfirmation('Удалить квиз, все его вопросы и историю прохождений?')) return
  deleting.value = id
  error.value = ''
  try {
    await store.remove(id)
    await load()
  } catch {
    error.value = 'Не удалось удалить квиз. Попробуйте ещё раз.'
  } finally {
    deleting.value = null
  }
}

async function setPublication(quiz: QuizSummary, published: boolean): Promise<void> {
  publishing.value = quiz.id
  error.value = ''
  try {
    const updated = await store.setPublication(quiz.id, published)
    const index = store.quizzes.findIndex((item) => item.id === quiz.id)
    if (index >= 0) store.quizzes[index] = updated
  } catch {
    error.value = published
      ? 'Не удалось опубликовать квиз. Попробуйте ещё раз.'
      : 'Не удалось снять квиз с публикации. Попробуйте ещё раз.'
  } finally {
    publishing.value = null
  }
}

async function copyShareLink(id: number): Promise<void> {
  try {
    if (!navigator.clipboard) throw new Error('Буфер обмена недоступен.')
    const path = router.resolve({ name: 'quiz-play', params: { id } }).href
    await navigator.clipboard.writeText(new URL(path, window.location.origin).toString())
    shareFeedback.value = { quizId: id, message: 'Ссылка скопирована.' }
  } catch {
    shareFeedback.value = { quizId: id, message: 'Не удалось скопировать ссылку.' }
  }
}
</script>

<template>
  <section class="page-stack">
    <ConfirmDialog v-if="confirmMessage" :message="confirmMessage" @resolve="finishConfirm" />
    <div class="page-heading">
      <div>
        <Breadcrumbs :items="[{ label: 'Кабинет', to: '/' }, { label: 'Мои квизы' }]" />
        <h1 class="page-title">Мои квизы</h1>
        <p class="page-description">Все ваши музыкальные идеи в одном месте.</p>
      </div>
      <RouterLink :to="{ name: 'quiz-create', query: route.query }" class="button button-primary">Создать квиз</RouterLink>
    </div>
    <div class="panel editor-actions">
      <label class="field grow">
        Поиск по названию
        <input v-model="search" class="input" type="search" maxlength="255" @input="scheduleSearch">
      </label>
      <div class="field grow">
        <span id="sort-label">Сортировка</span>
        <details ref="sortDetails" class="sort-dropdown" @keydown.esc.stop="closeSort(true)" @focusout="onSortFocusOut">
          <summary ref="sortTrigger" class="input sort-trigger" aria-labelledby="sort-label sort-current">
            <span id="sort-current">{{ sortLabels[sort] }}</span>
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
              <path d="m6 9 6 6 6-6" />
            </svg>
          </summary>
          <div class="sort-menu" role="group" aria-labelledby="sort-label">
            <button v-for="option in sortOptions" :key="option" type="button" class="sort-option"
              :aria-pressed="sort === option" @click="selectSort(option)">
              {{ sortLabels[option] }} <span v-if="sort === option" aria-hidden="true">✓</span>
            </button>
          </div>
        </details>
      </div>
    </div>
    <div v-if="error" role="alert" class="notice notice-error">
      {{ error }}
      <button type="button" class="text-link" @click="load">Повторить</button>
    </div>
    <p v-if="loading" role="status" class="panel muted">Загрузка…</p>
    <div v-else-if="!error && result && !result.data.length && search.trim()" class="panel">
      <p class="muted">По вашему запросу квизы не найдены.</p>
    </div>
    <div v-else-if="!error && result && !result.data.length" class="panel">
      <h2 class="section-title">У вас пока нет квизов.</h2>
      <p class="page-description">Создайте первый квиз и наполните его музыкой.</p>
      <RouterLink :to="{ name: 'quiz-create', query: route.query }" class="button button-secondary mt-5">Создать квиз</RouterLink>
    </div>
    <ul v-else-if="!error && result" class="quiz-grid">
      <li v-for="quiz in store.quizzes" :key="quiz.id" class="panel quiz-card">
        <div>
          <p class="eyebrow">Квиз</p>
          <h2 class="section-title mt-3">{{ quiz.title }}</h2>
          <p v-if="quiz.description" class="muted mt-2 text-sm leading-6">{{ quiz.description }}</p>
        </div>
        <div class="quiz-card-actions">
          <RouterLink :to="{ name: 'quiz-play', params: { id: quiz.id }, query: route.query }" class="button button-primary">Пройти</RouterLink>
          <div class="quiz-card-links">
            <RouterLink :to="{ name: 'quiz-attempts', params: { id: quiz.id }, query: route.query }" class="text-link">История</RouterLink>
            <RouterLink :to="{ name: 'quiz-leaderboard', params: { id: quiz.id }, query: route.query }" class="text-link">Турнирная таблица</RouterLink>
            <RouterLink :to="{ name: 'quiz-edit', params: { id: quiz.id }, query: route.query }" class="text-link">Редактировать</RouterLink>
            <button type="button" :disabled="deleting !== null" class="danger-link" @click="remove(quiz.id)">Удалить</button>
            <button type="button" class="text-link" :disabled="publishing === quiz.id"
              @click="setPublication(quiz, !quiz.is_published)">
              {{ publishing === quiz.id ? 'Сохранение…' : quiz.is_published ? 'Снять с публикации' : 'Опубликовать' }}
            </button>
            <button v-if="quiz.is_published" type="button" class="text-link" @click="copyShareLink(quiz.id)">
              Скопировать ссылку
            </button>
          </div>
          <p v-if="shareFeedback?.quizId === quiz.id" role="status" class="muted text-sm">
            {{ shareFeedback.message }}
          </p>
        </div>
      </li>
    </ul>
    <nav v-if="!loading && !error && result && result.meta.last_page > 1" aria-label="Страницы квизов" class="editor-actions">
      <button type="button" class="button button-secondary" :disabled="page <= 1" @click="updateQuery(page - 1)">Назад</button>
      <span>Страница {{ result.meta.current_page }} из {{ result.meta.last_page }}</span>
      <button type="button" class="button button-secondary" :disabled="page >= result.meta.last_page" @click="updateQuery(page + 1)">Далее</button>
    </nav>
  </section>
</template>
