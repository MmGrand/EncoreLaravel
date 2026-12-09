<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import Breadcrumbs from '../components/Breadcrumbs.vue'
import { useAuthStore } from '../stores/auth'
import { useQuizStore, type QuizStatistics } from '../stores/quiz'

const auth = useAuthStore()
const store = useQuizStore()
const router = useRouter()
const errorMessage = ref('')
const statistics = ref<QuizStatistics | null>(null)
const statisticsLoading = ref(false)
const statisticsError = ref('')
let generation = 0

async function loadStatistics(): Promise<void> {
  const currentGeneration = ++generation
  statisticsLoading.value = true
  statisticsError.value = ''
  try {
    const result = await store.loadStatistics()
    if (generation === currentGeneration) statistics.value = result
  } catch {
    if (generation === currentGeneration) statisticsError.value = 'Не удалось загрузить статистику.'
  } finally {
    if (generation === currentGeneration) statisticsLoading.value = false
  }
}

onMounted(() => { void loadStatistics() })
onBeforeUnmount(() => { generation++ })

async function signOut(): Promise<void> {
  errorMessage.value = ''

  try {
    await auth.logout()
    await router.replace({ name: 'login' })
  } catch {
    errorMessage.value = 'Не удалось выйти. Проверьте подключение и повторите попытку.'
  }
}

</script>

<template>
  <section class="page-stack">
    <div class="page-heading">
      <div>
        <Breadcrumbs :items="[{ label: 'Кабинет' }]" />
        <h1 class="page-title">Привет, {{ auth.user?.name }}</h1>
      </div>
      <div class="editor-actions">
        <RouterLink :to="{ name: 'my-profile' }" class="button button-primary">Мой профиль</RouterLink>
        <button type="button" class="button button-secondary" @click="signOut">Выйти</button>
      </div>
    </div>

    <p v-if="errorMessage" role="alert" class="notice notice-error">
      {{ errorMessage }}
    </p>

    <section class="panel page-stack" aria-labelledby="statistics-title">
      <div>
        <h2 id="statistics-title" class="section-title">Статистика ваших квизов</h2>
        <p class="muted mt-2">Результаты игроков, прошедших созданные вами квизы.</p>
      </div>
      <p v-if="statisticsLoading" role="status" class="muted">Загрузка статистики…</p>
      <div v-else-if="statisticsError" role="alert" class="notice notice-error">
        {{ statisticsError }}
        <button type="button" class="text-link" @click="loadStatistics">Повторить</button>
      </div>
      <template v-else-if="statistics">
        <dl class="dashboard-stats">
          <div class="dashboard-stat"><dt class="muted">Квизы</dt><dd>{{ statistics.quiz_count }}</dd></div>
          <div class="dashboard-stat"><dt class="muted">Прохождения ваших квизов</dt><dd>{{ statistics.attempt_count }}</dd></div>
          <div class="dashboard-stat"><dt class="muted">Точность ответов</dt><dd>{{ statistics.correct_percentage === null ? '—' : `${statistics.correct_percentage}%` }}</dd></div>
        </dl>
      </template>
    </section>

  </section>
</template>
