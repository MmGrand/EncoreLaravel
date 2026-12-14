<script setup lang="ts">
import axios from 'axios'
import { ref } from 'vue'
import { api } from '../lib/api'
import type { DeezerTrack } from '../stores/quiz'

type Result = DeezerTrack & { duration: number | null; cover: string | null }
type TrackPreview = DeezerTrack & { playback_url: string }
const emit = defineEmits<{ select: [track: DeezerTrack, preview: string] }>()
const query = ref('')
const searchInput = ref<HTMLInputElement | null>(null)
const results = ref<Result[]>([])
const searching = ref(false)
const selecting = ref<number | null>(null)
const coverErrors = ref(new Set<number>())
const searched = ref(false)
const error = ref('')

function clearQuery(): void {
  query.value = ''
  searchInput.value?.focus()
}

async function search(): Promise<void> {
  if (searching.value || selecting.value !== null || query.value.trim().length < 2) return
  searching.value = true
  searched.value = false
  error.value = ''
  results.value = []
  coverErrors.value.clear()
  try {
    const response = await api.get<{ data: Result[] }>('/deezer/search', { params: { q: query.value.trim() } })
    results.value = response.data.data
    searched.value = true
  } catch (cause) {
    error.value = axios.isAxiosError(cause) && cause.response?.status === 429
      ? 'Слишком много запросов. Повторите поиск позже.'
      : 'Не удалось получить записи Deezer. Попробуйте ещё раз.'
  } finally {
    searching.value = false
  }
}

function formatDuration(seconds: number): string {
  return `${Math.floor(seconds / 60)}:${String(seconds % 60).padStart(2, '0')}`
}

async function select(result: Result): Promise<void> {
  if (selecting.value !== null) return
  selecting.value = result.id
  error.value = ''
  try {
    const { data: track } = await api.get<TrackPreview>(`/deezer/tracks/${result.id}/preview`)
    emit('select', { id: track.id, artist: track.artist, title: track.title }, track.playback_url)
  } catch (cause) {
    const status = axios.isAxiosError(cause) ? cause.response?.status : undefined
    error.value = status === 422 ? 'У этой записи нет доступного превью или данных. Выберите другую песню.'
      : status === 429 ? 'Слишком много запросов. Повторите выбор позже.'
        : 'Не удалось загрузить превью. Попробуйте ещё раз.'
  } finally {
    selecting.value = null
  }
}

</script>

<template>
  <section class="space-y-3">
    <div class="grid gap-2 sm:grid-cols-[minmax(0,1fr)_auto] sm:items-end">
      <div class="field">
        <label for="deezer-query">Песня или исполнитель в Deezer</label>
        <div class="relative">
          <input id="deezer-query" ref="searchInput" v-model="query" type="search" class="input deezer-query" maxlength="150"
            :disabled="searching || selecting !== null" @keydown.enter.prevent="search" />
          <button v-if="query" type="button" aria-label="Очистить поиск" :disabled="searching || selecting !== null"
            class="muted absolute inset-e-2 top-1/2 grid size-8 -translate-y-1/2 cursor-pointer place-items-center rounded-lg enabled:hover:bg-(--surface-raised) enabled:hover:text-(--text) disabled:opacity-50"
            @click="clearQuery">
            <svg viewBox="0 0 16 16" width="16" height="16" fill="none" stroke="currentColor"
              stroke-width="1.5" stroke-linecap="round" aria-hidden="true">
              <path d="m4 4 8 8m0-8-8 8" />
            </svg>
          </button>
        </div>
      </div>
      <button type="button" class="button button-secondary min-h-12" :disabled="searching || selecting !== null || query.trim().length < 2"
        @click="search">Найти запись</button>
    </div>
    <p v-if="searching" role="status">Поиск…</p>
    <p v-if="error" role="alert" class="notice notice-error">{{ error }}</p>
    <p v-if="searched && !results.length" role="status">Записи не найдены.</p>
    <p v-if="selecting !== null" role="status">Загрузка превью…</p>
    <ul v-if="results.length" aria-label="Результаты поиска Deezer" tabindex="0"
      class="max-h-64 overflow-y-auto overscroll-contain rounded-xl border border-(--border) bg-(--page) p-2">
      <li v-for="track in results" :key="track.id">
        <button type="button" class="flex min-h-16 w-full cursor-pointer items-center gap-3 rounded-lg px-3 py-2 text-left enabled:hover:bg-(--surface-raised) focus-visible:bg-(--surface-raised) disabled:cursor-wait"
          :disabled="selecting !== null" @click="select(track)">
          <span class="grid size-11 shrink-0 place-items-center overflow-hidden rounded-md bg-(--surface-input)" aria-hidden="true">
            <img v-if="track.cover && !coverErrors.has(track.id)" :src="track.cover" alt="" width="44" height="44"
              class="size-full object-cover" loading="lazy" @error="coverErrors.add(track.id)" />
            <span v-else>♫</span>
          </span>
          <span class="min-w-0 flex-1 wrap-anywhere">
            <strong class="block text-sm">{{ track.title }}</strong>
            <span class="muted block text-xs">{{ track.artist }}<template v-if="track.duration !== null"> · {{ formatDuration(track.duration) }}</template></span>
          </span>
        </button>
      </li>
    </ul>
  </section>
</template>

<style scoped>
.deezer-query {
  padding-inline-end: 2.75rem;
}

.deezer-query::-webkit-search-cancel-button {
  appearance: none;
}
</style>
