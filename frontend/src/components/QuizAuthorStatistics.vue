<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from 'vue'
import { useQuizStore, type QuizStatistics } from '../stores/quiz'

const store = useQuizStore()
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
</script>

<template>
  <p v-if="statisticsLoading" role="status" class="muted">Загрузка статистики…</p>
  <div v-else-if="statisticsError" role="alert" class="notice notice-error">
    {{ statisticsError }}
    <button type="button" class="text-link" @click="loadStatistics">Повторить</button>
  </div>
  <dl v-else-if="statistics" class="profile-metrics">
    <div>
      <dt>Созданные квизы</dt>
      <dd>{{ statistics.quiz_count }}</dd>
    </div>
    <div>
      <dt>Прохождения ваших квизов</dt>
      <dd>{{ statistics.attempt_count }}</dd>
    </div>
    <div>
      <dt>Точность ответов игроков</dt>
      <dd>{{ statistics.correct_percentage === null ? '—' : `${statistics.correct_percentage}%` }}</dd>
    </div>
  </dl>
</template>
