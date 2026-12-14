<script setup lang="ts">
import { isAxiosError } from 'axios'
import { nextTick, onBeforeUnmount, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import ConfirmDialog from '../components/ConfirmDialog.vue'
import Breadcrumbs from '../components/Breadcrumbs.vue'
import DisclosureDropdown from '../components/DisclosureDropdown.vue'
import OptionDropdown from '../components/OptionDropdown.vue'
import SuccessNotice from '../components/SuccessNotice.vue'
import { useConfirm } from '../lib/confirm'
import { useQuizStore, type QuizListPage, type QuizPublicationMode, type QuizSort, type QuizSummary } from '../stores/quiz'

const store = useQuizStore()
const route = useRoute()
const router = useRouter()
const loading = ref(true)
const deleting = ref<number | null>(null)
const publishing = ref<number | null>(null)
const submitting = ref<number | null>(null)
const choosingPublication = ref<number | null>(null)
const publicationMode = ref<QuizPublicationMode>('ranked')
const publicationOptions: { value: QuizPublicationMode; label: string }[] = [
  { value: 'ranked', label: 'Рейтинговый' },
  { value: 'guest', label: 'Гостевой' },
]
const actionFeedback = ref<{ quizId: number; message: string; error?: boolean } | null>(null)
const feedbackVersion = ref(0)
const actionClass = 'block w-full rounded-lg px-3 py-2 text-left text-sm font-medium hover:bg-[var(--surface-input)] focus-visible:bg-[var(--surface-input)]'
const error = ref('')
const search = ref('')
const sort = ref<QuizSort>('newest')
const sortOptions: { value: QuizSort; label: string }[] = [
  { value: 'newest', label: 'Сначала новые' },
  { value: 'oldest', label: 'Сначала старые' },
  { value: 'title_asc', label: 'Название А–Я' },
  { value: 'title_desc', label: 'Название Я–А' },
]
const page = ref(1)
const result = ref<QuizListPage | null>(null)
const { confirmation, requestConfirmation, finish: finishConfirm } = useConfirm()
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
  sort.value = sortOptions.find(option => option.value === query.sort)?.value ?? 'newest'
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

function selectSort(value: QuizSort): void {
  sort.value = value
  updateQuery(1)
}

onBeforeUnmount(() => {
  generation++
  clearTimeout(searchTimer)
})

async function remove(id: number): Promise<void> {
  if (!await requestConfirmation('Удалить квиз, все его вопросы и историю прохождений?', 'Удалить квиз')) return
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

async function choosePublication(quiz: QuizSummary): Promise<void> {
  if (quiz.is_published || quiz.publication_mode) {
    await setPublication(quiz, !quiz.is_published)
    return
  }

  choosingPublication.value = quiz.id
  publicationMode.value = 'ranked'
  await nextTick()
  document.getElementById(`publication-mode-${quiz.id}`)?.querySelector('summary')?.focus()
}

async function setPublication(quiz: QuizSummary, published: boolean, mode?: QuizPublicationMode): Promise<void> {
  publishing.value = quiz.id
  error.value = ''
  actionFeedback.value = null
  try {
    const updated = mode
      ? await store.setPublication(quiz.id, published, mode)
      : await store.setPublication(quiz.id, published)
    const index = store.quizzes.findIndex((item) => item.id === quiz.id)
    if (index >= 0) store.quizzes[index] = { ...updated, daily_submission: store.quizzes[index]?.daily_submission }
    choosingPublication.value = null
    actionFeedback.value = { quizId: quiz.id, message: updated.is_published ? 'Квиз опубликован.' : 'Квиз снят с публикации.' }
    feedbackVersion.value++
  } catch {
    error.value = published
      ? 'Не удалось опубликовать квиз. Попробуйте ещё раз.'
      : 'Не удалось снять квиз с публикации. Попробуйте ещё раз.'
  } finally {
    publishing.value = null
  }
}

async function submitForDaily(id: number): Promise<void> {
  submitting.value = id
  actionFeedback.value = null
  try {
    const submission = await store.submitForDaily(id)
    const quiz = store.quizzes.find(item => item.id === id)
    if (quiz) quiz.daily_submission = submission
  } catch (error) {
    const message = isAxiosError(error) && error.response?.status === 422
      ? 'Для квиза дня нужно ровно 10 вопросов.'
      : 'Не удалось отправить заявку. Попробуйте ещё раз.'
    actionFeedback.value = { quizId: id, message, error: true }
  } finally {
    submitting.value = null
  }
}

async function copyShareLink(quiz: QuizSummary): Promise<void> {
  try {
    if (!navigator.clipboard) throw new Error('Буфер обмена недоступен.')
    const name = quiz.publication_mode === 'guest' ? 'quiz-guest-play' : 'quiz-play'
    const path = router.resolve({ name, params: { id: quiz.id } }).href
    await navigator.clipboard.writeText(new URL(path, window.location.origin).toString())
    actionFeedback.value = { quizId: quiz.id, message: 'Ссылка скопирована.' }
    feedbackVersion.value++
  } catch {
    actionFeedback.value = { quizId: quiz.id, message: 'Не удалось скопировать ссылку.', error: true }
  }
}
</script>

<template>
  <section class="page-stack">
    <ConfirmDialog v-if="confirmation" v-bind="confirmation" @resolve="finishConfirm" />
    <div class="page-heading">
      <div>
        <Breadcrumbs :items="[{ label: 'Мои квизы' }]" />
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
      <OptionDropdown class="grow" label="Сортировка" :value="sort" :options="sortOptions" @select="selectSort" />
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
    <ul v-else-if="result?.data.length" class="quiz-grid">
      <li v-for="quiz in store.quizzes" :key="quiz.id" class="panel quiz-card">
        <div>
          <p class="eyebrow">{{ quiz.publication_mode === 'guest' ? 'Гостевой квиз' : 'Квиз' }}</p>
          <h2 class="section-title mt-3">{{ quiz.title }}</h2>
          <p v-if="quiz.description" class="muted mt-2 text-sm leading-6">{{ quiz.description }}</p>
          <p v-if="quiz.daily_submission" class="muted mt-2 text-sm" role="status">
            {{ quiz.daily_submission.status === 'scheduled'
              ? `Квиз дня назначен на ${quiz.daily_submission.date?.split('-').reverse().join('.')}.`
              : quiz.daily_submission.status === 'pending' ? 'Заявка на квиз дня на рассмотрении.' : 'Заявка на квиз дня отклонена.' }}
          </p>
        </div>
        <div class="quiz-card-actions justify-between">
          <RouterLink :to="{ name: quiz.is_published && quiz.publication_mode === 'guest' ? 'quiz-guest-play' : 'quiz-play', params: { id: quiz.id }, query: route.query }"
            class="button button-primary">Пройти</RouterLink>
          <DisclosureDropdown compact :label="`Действия для квиза «${quiz.title}»`">
            <template #trigger>Действия</template>
            <template #default="{ close }">
              <RouterLink :to="{ name: 'quiz-edit', params: { id: quiz.id }, query: route.query }"
                :class="actionClass" @click="close(false)">Редактировать</RouterLink>
              <RouterLink :to="{ name: 'quiz-attempts', params: { id: quiz.id }, query: route.query }"
                :class="actionClass" @click="close(false)">История</RouterLink>
              <RouterLink v-if="quiz.publication_mode !== 'guest'" :to="{ name: 'quiz-leaderboard', params: { id: quiz.id }, query: route.query }"
                :class="actionClass" @click="close(false)">Турнирная таблица</RouterLink>
              <hr class="my-0.5 border-[var(--border)]">
              <button type="button" :class="actionClass" :disabled="publishing === quiz.id"
                @click="close(); choosePublication(quiz)">
                {{ publishing === quiz.id ? 'Сохранение…' : quiz.is_published ? 'Снять с публикации' : 'Опубликовать' }}
              </button>
              <button v-if="quiz.is_published" type="button" :class="actionClass" @click="close(); copyShareLink(quiz)">
                Скопировать ссылку
              </button>
              <button v-if="!quiz.daily_submission" type="button" :class="actionClass" :disabled="submitting !== null"
                @click="close(); submitForDaily(quiz.id)">Предложить для квиза дня</button>
              <hr class="my-0.5 border-[var(--border)]">
              <button type="button" :disabled="deleting !== null" :class="actionClass" class="text-[var(--danger)]"
                @click="close(); remove(quiz.id)">Удалить</button>
            </template>
          </DisclosureDropdown>
          <p v-if="publishing === quiz.id" role="status" class="muted basis-full text-sm">Сохраняем изменения…</p>
          <p v-else-if="submitting === quiz.id" role="status" class="muted basis-full text-sm">Отправляем заявку…</p>
          <template v-else-if="actionFeedback?.quizId === quiz.id">
            <p v-if="actionFeedback.error" role="alert" class="notice notice-error basis-full">{{ actionFeedback.message }}</p>
            <SuccessNotice v-else :key="feedbackVersion" @dismiss="actionFeedback = null">
              {{ actionFeedback.message }}
            </SuccessNotice>
          </template>
        </div>
        <form v-if="choosingPublication === quiz.id" class="grid gap-3" @submit.prevent="setPublication(quiz, true, publicationMode)">
          <OptionDropdown :id="`publication-mode-${quiz.id}`" label="Режим публикации" :value="publicationMode"
            :options="publicationOptions" :disabled="publishing !== null" :described-by="`publication-help-${quiz.id}`"
            @select="publicationMode = $event" />
          <p :id="`publication-help-${quiz.id}`" class="muted text-sm">
            {{ publicationMode === 'guest'
              ? 'Друзья смогут сыграть без аккаунта. Результаты не сохраняются.'
              : 'Игрокам нужен аккаунт. Первое прохождение учитывается в рейтинге.' }}
            После публикации режим изменить нельзя.
          </p>
          <div class="editor-actions">
            <button type="submit" class="button button-primary" :disabled="publishing !== null">Опубликовать квиз</button>
            <button type="button" class="button button-secondary" :disabled="publishing !== null" @click="choosingPublication = null">Отмена</button>
          </div>
        </form>
      </li>
    </ul>
    <nav v-if="!loading && !error && result && result.meta.last_page > 1" aria-label="Страницы квизов" class="editor-actions">
      <button type="button" class="button button-secondary" :disabled="page <= 1" @click="updateQuery(page - 1)">Назад</button>
      <span>Страница {{ result.meta.current_page }} из {{ result.meta.last_page }}</span>
      <button type="button" class="button button-secondary" :disabled="page >= result.meta.last_page" @click="updateQuery(page + 1)">Далее</button>
    </nav>
  </section>
</template>
