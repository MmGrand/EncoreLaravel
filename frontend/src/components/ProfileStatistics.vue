<script setup lang="ts">
import { nextTick, ref } from 'vue'
import QuizAuthorStatistics from './QuizAuthorStatistics.vue'

defineProps<{
  statistics: {
    published_quiz_count: number
    ranked_game_count: number
    correct_percentage: number | null
  }
  isOwn: boolean
}>()

const tabs = [
  { id: 'overview', label: 'Обзор' },
  { id: 'author', label: 'Мои квизы' },
] as const
type StatisticsTab = typeof tabs[number]['id']

const activeTab = ref<StatisticsTab>('overview')
const authorOpened = ref(false)
const tabList = ref<HTMLElement | null>(null)

function selectTab(tab: StatisticsTab): void {
  activeTab.value = tab
  if (tab === 'author') authorOpened.value = true
}

function handleTabKeydown(event: KeyboardEvent): void {
  let nextTab: StatisticsTab
  switch (event.key) {
    case 'Home': nextTab = 'overview'; break
    case 'End': nextTab = 'author'; break
    case 'ArrowLeft':
    case 'ArrowRight':
      nextTab = activeTab.value === 'overview' ? 'author' : 'overview'
      break
    default: return
  }

  event.preventDefault()
  selectTab(nextTab)
  void nextTick(() => tabList.value?.querySelector<HTMLButtonElement>('[aria-selected="true"]')?.focus())
}
</script>

<template>
  <section class="panel profile-statistics min-w-0 p-4! sm:p-5!" aria-labelledby="profile-statistics-title">
    <h2 id="profile-statistics-title" class="section-title">{{ isOwn ? 'Статистика' : 'Статистика игрока' }}</h2>
    <div v-if="isOwn" ref="tabList" class="results-tabs" role="tablist" aria-labelledby="profile-statistics-title"
      @keydown="handleTabKeydown">
      <button v-for="tab in tabs" :id="`profile-stats-${tab.id}-tab`" :key="tab.id" type="button" class="results-tab"
        role="tab" :aria-controls="`profile-stats-${tab.id}-panel`" :aria-selected="activeTab === tab.id"
        :tabindex="activeTab === tab.id ? 0 : -1" @click="selectTab(tab.id)">
        {{ tab.label }}
      </button>
    </div>

    <div v-show="activeTab === 'overview' || !isOwn" :id="isOwn ? 'profile-stats-overview-panel' : undefined"
      :role="isOwn ? 'tabpanel' : undefined" :aria-labelledby="isOwn ? 'profile-stats-overview-tab' : undefined"
      :tabindex="isOwn ? 0 : undefined">
      <dl class="profile-metrics">
        <div>
          <dt>Опубликованные квизы</dt>
          <dd>{{ statistics.published_quiz_count }}</dd>
        </div>
        <div>
          <dt>Зачётные игры в опубликованных квизах</dt>
          <dd>{{ statistics.ranked_game_count }}</dd>
        </div>
        <div>
          <dt>Точность ответов</dt>
          <dd>{{ statistics.correct_percentage === null ? '—' : `${statistics.correct_percentage}%` }}</dd>
        </div>
      </dl>
    </div>

    <div v-if="isOwn" v-show="activeTab === 'author'" id="profile-stats-author-panel"
      role="tabpanel" aria-labelledby="profile-stats-author-tab" tabindex="0">
      <QuizAuthorStatistics v-if="authorOpened" />
    </div>
  </section>
</template>

<style scoped>
.profile-statistics { display: grid; gap: .85rem; }
</style>
