<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { useAuthStore } from '../stores/auth'
import { useQuizStore, type DailyQuizzes } from '../stores/quiz'

const auth = useAuthStore()
const store = useQuizStore()
const daily = ref<DailyQuizzes | null>(null)
const loading = ref(false)
const error = ref(false)
const dateFormat = new Intl.DateTimeFormat('ru-RU', { day: 'numeric', month: 'long', timeZone: 'UTC' })
const dateLabel = computed(() => daily.value
  ? dateFormat.format(new Date(`${daily.value.date}T00:00:00Z`))
  : '')
const cards = computed(() => [
  { label: 'От сообщества', quiz: daily.value?.community, author: daily.value?.community?.author },
  { label: 'Случайная тема', quiz: daily.value?.automatic },
])
let refreshTimer: ReturnType<typeof setTimeout> | undefined
let active = true

async function load(): Promise<void> {
  if (loading.value) return
  clearTimeout(refreshTimer)
  loading.value = true
  error.value = false
  try {
    const response = await store.loadDaily()
    if (!active) return
    daily.value = response
    const delay = Date.parse(response.next_release_at) - Date.now()
    refreshTimer = setTimeout(load, delay > 0 ? delay + 500 : 60_000)
  } catch {
    if (active) {
      daily.value = null
      error.value = true
    }
  } finally {
    loading.value = false
  }
}

onMounted(() => {
  void load()
  window.addEventListener('focus', load)
})

onBeforeUnmount(() => {
  active = false
  clearTimeout(refreshTimer)
  window.removeEventListener('focus', load)
})
</script>

<template>
  <section class="page-stack" aria-labelledby="home-title">
    <div class="page-heading">
      <div>
        <h1 id="home-title" class="page-title">Квизы дня</h1>
        <p v-if="daily" class="page-description">
          <time :datetime="daily.date">{{ dateLabel }}</time> · Новый выпуск в 00:00 по Москве
        </p>
        <p v-if="!auth.user" class="mt-2 text-sm">Для игры на рейтинг нужен аккаунт.</p>
      </div>
      <div class="editor-actions">
        <RouterLink :to="{ name: 'quiz-catalog' }" class="button button-secondary">Каталог</RouterLink>
        <RouterLink :to="{ name: 'quiz-create' }" class="button button-secondary">Создать квиз</RouterLink>
      </div>
    </div>

    <p v-if="loading && !daily" class="panel muted" role="status">Загружаем квизы дня…</p>
    <p v-else-if="error" class="notice notice-error" role="alert">
      Не удалось загрузить квизы дня.
      <button type="button" class="text-link" @click="load">Повторить</button>
    </p>
    <ul v-else-if="daily" class="grid gap-5 md:grid-cols-[1.4fr_1fr]">
      <li v-for="card in cards" :key="card.label" class="daily-poster flex flex-col justify-between gap-12 overflow-hidden rounded-[1.75rem] text-white" :class="card.label === 'От сообщества' ? 'community-poster' : 'genre-poster'">
        <div>
          <p v-if="card.quiz" class="font-bold uppercase tracking-widest">{{ card.label }}</p>
          <h2 class="text-3xl font-black tracking-tight sm:text-5xl" :class="{ 'mt-3': card.quiz }">{{ card.quiz?.title ?? card.label }}</h2>
          <p v-if="card.author" class="mt-2 text-sm">Автор · {{ card.author }}</p>
          <p v-if="!card.quiz" class="mt-2 text-sm">Выпуск ещё не готов.</p>
        </div>
        <RouterLink v-if="!card.quiz && card.label === 'От сообщества'" class="button button-secondary self-start" :to="{ name: 'quiz-create', query: { calendar: '1' } }">Календарь выпусков</RouterLink>
        <div v-if="card.quiz" class="quiz-card-actions">
          <RouterLink :to="{ name: 'quiz-play', params: { id: card.quiz.quiz_id } }" class="button button-primary">Играть</RouterLink>
          <RouterLink :to="{ name: 'quiz-leaderboard', params: { id: card.quiz.quiz_id } }" class="button button-secondary">Рейтинг</RouterLink>
        </div>
      </li>
    </ul>
  </section>
</template>

<style scoped>
.daily-poster {
  padding: clamp(1.5rem, 4vw, 3rem);
  min-height: 20rem;
  background-position: center, right -3rem bottom -3rem;
  background-repeat: no-repeat;
  background-size: cover, auto 78%;
  overflow-wrap: anywhere;
}
.community-poster {
  background-color: #681f54;
  background-image: linear-gradient(105deg, #681f54 8%, #681f54aa 55%, transparent), url(/avatars/vinyl.webp);
}
.genre-poster {
  background-color: #124c57;
  background-image: linear-gradient(105deg, #124c57 8%, #124c57aa 55%, transparent), url(/avatars/synth.webp);
}
</style>
