<script setup lang="ts">
import { onBeforeUnmount, ref, watch } from 'vue'
import VolumeControl from './VolumeControl.vue'
import { api } from '../lib/api'
import { useSoundStore } from '../stores/sound'

const props = defineProps<{ savedPath: string; audio: Blob | null; beforePlay?: () => Promise<void | string>; loadPlaybackUrl?: () => Promise<string>; quizPlayer?: boolean }>()
const emit = defineEmits<{
  started: []
}>()
const sound = useSoundStore()
const element = ref<HTMLAudioElement | null>(null)
const playButton = ref<HTMLButtonElement | null>(null)
const loading = ref(false)
const playing = ref(false)
const current = ref(0)
const duration = ref(0)
const error = ref('')
let objectUrl = ''
let generation = 0

defineExpose({ focusPlay: () => playButton.value?.focus({ preventScroll: true }) })

function reset(): void {
  generation += 1
  const player = element.value
  if (player) {
    player.pause()
    player.removeAttribute('src')
    player.load()
  }
  if (objectUrl) URL.revokeObjectURL(objectUrl)
  objectUrl = ''
  playing.value = false
  loading.value = false
  current.value = 0
  duration.value = 0
  error.value = ''
}

watch(() => [props.savedPath, props.audio], reset)
watch([element, () => sound.volume], ([player, value]) => {
  if (player) player.volume = value
}, { immediate: true })
onBeforeUnmount(reset)

async function toggle(): Promise<void> {
  const player = element.value
  if (!player || loading.value) return
  if (!player.paused) {
    player.pause()
    return
  }
  const request = generation
  error.value = ''
  loading.value = true
  try {
    const preparedUrl = props.beforePlay ? await props.beforePlay() : undefined
    if (request !== generation) return
    if (!player.getAttribute('src')) {
      if (props.audio) {
        objectUrl = URL.createObjectURL(props.audio)
        player.src = objectUrl
      } else {
        const url = preparedUrl || (props.loadPlaybackUrl
          ? await props.loadPlaybackUrl()
          : (await api.post<{ playback_url: string }>('/audio/playback-url', { object_key: props.savedPath })).data.playback_url)
        if (request !== generation) return
        player.src = url
      }
    }
    await player.play()
  } catch {
    if (request === generation) {
      player.pause()
      player.removeAttribute('src')
      if (objectUrl) URL.revokeObjectURL(objectUrl)
      objectUrl = ''
      error.value = 'Не удалось воспроизвести аудио. Попробуйте ещё раз.'
    }
  } finally {
    if (request === generation) loading.value = false
  }
}

function mediaError(): void {
  if (!element.value?.getAttribute('src')) return
  element.value.removeAttribute('src')
  if (objectUrl) URL.revokeObjectURL(objectUrl)
  objectUrl = ''
  playing.value = false
  error.value = 'Не удалось загрузить аудио. Попробуйте ещё раз.'
}

function updateTime(): void {
  if (!element.value) return
  current.value = element.value.currentTime
  duration.value = Number.isFinite(element.value.duration) ? element.value.duration : 0
}

function seek(event: Event): void {
  if (element.value) element.value.currentTime = Number((event.target as HTMLInputElement).value)
}

function formatTime(seconds: number): string {
  const whole = Math.floor(seconds)
  return `${Math.floor(whole / 60)}:${String(whole % 60).padStart(2, '0')}`
}

function preventRepeatedPlay(event: KeyboardEvent): void {
  if (event.repeat) event.preventDefault()
}
</script>

<template>
  <div class="audio-player" :class="{ 'quiz-audio-player': quizPlayer }">
    <audio ref="element" preload="metadata" @play="playing = true; emit('started')" @pause="playing = false" @ended="playing = false"
      @timeupdate="updateTime" @loadedmetadata="updateTime" @error="mediaError" />
    <button ref="playButton" type="button" class="button button-primary icon-button" :disabled="loading"
      :aria-label="playing ? 'Пауза' : 'Воспроизвести аудио'" @keydown.enter="preventRepeatedPlay" @click="toggle">
      <span aria-hidden="true">{{ playing ? '❚❚' : '▶' }}</span>
    </button>
    <span v-if="quizPlayer" class="quiz-audio-label">{{ playing ? 'Слушаем трек' : 'Воспроизвести трек' }}</span>
    <input type="range" min="0" :max="duration || 0" step="0.01" :value="current" :disabled="!duration"
      aria-label="Позиция воспроизведения" class="audio-progress" @input="seek" />
    <span class="muted text-sm">{{ formatTime(current) }} / {{ formatTime(duration) }}</span>
    <span v-if="loading" role="status" class="muted text-sm">Загрузка…</span>
    <VolumeControl />
    <p v-if="error" role="alert" class="notice notice-error w-full">{{ error }}</p>
  </div>
</template>

<style scoped src="./AudioPlayer.css"></style>
