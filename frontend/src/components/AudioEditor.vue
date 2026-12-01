<script setup lang="ts">
import { onBeforeUnmount, ref, watch } from 'vue'
import WaveSurfer from 'wavesurfer.js'
import RegionsPlugin from 'wavesurfer.js/plugins/regions'
import {
  audioBufferToWav,
  MAX_FRAGMENT_DURATION_SECONDS,
  MAX_FRAGMENT_SIZE_BYTES,
  MAX_SOURCE_SIZE_BYTES,
  readAudioDuration,
  validateSourceFile,
} from '../lib/audio'
import { useSoundStore } from '../stores/sound'

const DEFAULT_FRAGMENT_DURATION_SECONDS = 20

const emit = defineEmits<{
  prepared: [audio: Blob]
  processing: [active: boolean]
  dirty: [active: boolean]
}>()

const waveform = ref<HTMLDivElement | null>(null)
const errorMessage = ref('')
const isReady = ref(false)
const isProcessing = ref(false)
const isPlaying = ref(false)
const sound = useSoundStore()
const startText = ref('00:00.0')
const endText = ref('00:00.0')
const duration = ref(0)
const rangeError = ref('')
let wavesurfer: WaveSurfer | null = null
let regions: ReturnType<typeof RegionsPlugin.create> | null = null
let regionId: string | null = null
let objectUrl: string | null = null
let audioContext: AudioContext | null = null
let selectedBuffer: AudioBuffer | null = null
let disposed = false
let metadataController: AbortController | null = null

function cleanupPlayer(): void {
  regionId = null
  regions = null
  if (wavesurfer) {
    wavesurfer.destroy()
    wavesurfer = null
  }
  if (objectUrl) {
    URL.revokeObjectURL(objectUrl)
    objectUrl = null
  }
  if (audioContext) {
    void audioContext.close()
    audioContext = null
  }
  selectedBuffer = null
  isReady.value = false
  isPlaying.value = false
  emit('dirty', false)
}

async function onFileChange(event: Event): Promise<void> {
  if (isProcessing.value) return
  const input = event.target as HTMLInputElement
  const file = input.files?.[0]
  if (!file) return
  if (isReady.value && !window.confirm('Неподтверждённое выделение аудио будет потеряно. Продолжить?')) {
    input.value = ''
    return
  }
  input.value = ''

  errorMessage.value = ''
  cleanupPlayer()
  if (file.size > MAX_SOURCE_SIZE_BYTES) {
    errorMessage.value = 'Исходный файл больше 100 MiB.'
    return
  }

  isProcessing.value = true
  emit('processing', true)
  try {
    metadataController = new AbortController()
    let sourceDuration: number
    try {
      sourceDuration = await readAudioDuration(file, metadataController.signal)
    } catch (error) {
      if (!disposed) {
        errorMessage.value = error instanceof Error ? error.message : 'Не удалось определить длительность аудиофайла.'
      }
      return
    } finally {
      metadataController = null
    }
    if (disposed) return

    const metadataError = validateSourceFile(file, sourceDuration)
    if (metadataError) {
      errorMessage.value = metadataError
      return
    }

    objectUrl = URL.createObjectURL(file)
    audioContext = new AudioContext()
    const decoded = await file.arrayBuffer()
    if (disposed) return
    selectedBuffer = await audioContext.decodeAudioData(decoded)
    if (disposed) return

    const validationError = validateSourceFile(file, selectedBuffer.duration)
    if (validationError) {
      cleanupPlayer()
      errorMessage.value = validationError
      return
    }

    const styles = getComputedStyle(document.documentElement)
    wavesurfer = WaveSurfer.create({
      container: waveform.value!,
      waveColor: styles.getPropertyValue('--wave').trim(),
      progressColor: styles.getPropertyValue('--wave-progress').trim(),
      height: 120,
    })
    wavesurfer.setVolume(sound.volume)
    wavesurfer.on('play', () => { isPlaying.value = true })
    wavesurfer.on('pause', () => { isPlaying.value = false })
    wavesurfer.on('finish', () => { isPlaying.value = false })
    wavesurfer.on('timeupdate', (time) => {
      const range = getRegionRange()
      if (wavesurfer?.isPlaying() && range && time >= range.end) {
        wavesurfer.pause()
      }
    })
    regions = wavesurfer.registerPlugin(RegionsPlugin.create())

    await wavesurfer.load(objectUrl)
    if (disposed) return

    const end = Math.min(selectedBuffer.duration, DEFAULT_FRAGMENT_DURATION_SECONDS)
    const region = regions.addRegion({
      start: 0,
      end,
      drag: true,
      resize: true,
      maxLength: MAX_FRAGMENT_DURATION_SECONDS,
      color: styles.getPropertyValue('--wave-region').trim(),
    })
    regionId = region.id
    updateRange(region.start, region.end)
    regions.on('region-update', (updated) => {
      if (updated.id === regionId) updateRange(updated.start, updated.end)
    })
    isReady.value = true
    emit('dirty', true)
  } catch {
    if (!disposed) {
      cleanupPlayer()
      errorMessage.value = 'Не удалось декодировать аудиофайл. Проверьте формат или повреждение файла.'
    }
  } finally {
    isProcessing.value = false
    emit('processing', false)
  }
}

function updateRange(start: number, end: number): void {
  startText.value = formatTime(start)
  endText.value = formatTime(Math.min(end, selectedBuffer?.duration ?? end))
  duration.value = end - start
  rangeError.value = ''
}

function formatTime(seconds: number): string {
  const ms = Math.floor(seconds * 1000 + 1e-7)
  const minutes = Math.floor(ms / 60000)
  const wholeSeconds = Math.floor(ms / 1000) % 60
  const fraction = String(ms % 1000).padStart(3, '0').replace(/0+$/, '') || '0'
  return `${String(minutes).padStart(2, '0')}:${String(wholeSeconds).padStart(2, '0')}.${fraction}`
}

function parseTime(value: string): number | null {
  const parts = /^(\d{1,2}):([0-5]\d)(?:[.,](\d{1,3}))?$/.exec(value.trim())
  if (!parts) return null
  return Number(parts[1]) * 60 + Number(parts[2]) + Number(`0.${parts[3] ?? '0'}`)
}

function applyRange(): boolean {
  const start = parseTime(startText.value)
  const end = parseTime(endText.value)
  const region = regions?.getRegions().find((item) => item.id === regionId)
  if (start === null || end === null ||
      !selectedBuffer || start < 0 || start >= end || end > selectedBuffer.duration ||
      end - start > MAX_FRAGMENT_DURATION_SECONDS || !region) {
    rangeError.value = 'Укажите время в формате мм:сс.д: конец должен быть больше начала, внутри файла, а длительность — не более 30 секунд.'
    return false
  }
  region.setOptions({ start, end })
  updateRange(start, end)
  return true
}

function adjustTime(side: 'start' | 'end', delta: number): void {
  const field = side === 'start' ? startText : endText
  const value = parseTime(field.value)
  if (value === null || value + delta < 0) {
    rangeError.value = 'Укажите корректное время в формате мм:сс.д.'
    return
  }
  field.value = formatTime(Math.round((value + delta) * 1000) / 1000)
  applyRange()
}

function getRegionRange(): { start: number; end: number } | null {
  if (!regions || !regionId) return null
  const region = regions.getRegions().find((item) => item.id === regionId)
  return region ? { start: region.start, end: region.end } : null
}

async function togglePlayback(): Promise<void> {
  if (wavesurfer?.isPlaying()) {
    wavesurfer.pause()
    return
  }
  if (!applyRange()) return
  const range = getRegionRange()
  if (!range || !wavesurfer) return

  const currentTime = wavesurfer.getCurrentTime()
  const start = currentTime >= range.start && currentTime < range.end
    ? currentTime
    : range.start

  try {
    await wavesurfer.play(start, range.end)
  } catch {
    errorMessage.value = 'Не удалось воспроизвести аудиофрагмент.'
  }
}

watch(() => sound.volume, (value) => wavesurfer?.setVolume(value))

function prepareFragment(): void {
  if (!selectedBuffer) return

  if (!applyRange()) return
  const range = getRegionRange()
  if (!range) {
    errorMessage.value = 'Сначала выделите фрагмент на дорожке.'
    return
  }

  const duration = range.end - range.start
  if (duration <= 0 || duration > MAX_FRAGMENT_DURATION_SECONDS) {
    errorMessage.value = 'Длина фрагмента должна быть от 0 до 30 секунд.'
    return
  }

  errorMessage.value = ''
  try {
    const sampleRate = selectedBuffer.sampleRate
    const startFrame = Math.floor(range.start * sampleRate)
    const endFrame = Math.min(selectedBuffer.length, Math.floor(range.end * sampleRate), startFrame + sampleRate * MAX_FRAGMENT_DURATION_SECONDS)
    const frameCount = Math.max(0, endFrame - startFrame)
    if (frameCount === 0) {
      errorMessage.value = 'Фрагмент слишком короткий.'
      return
    }
    const fragment = new AudioBuffer({
      length: frameCount,
      numberOfChannels: selectedBuffer.numberOfChannels,
      sampleRate,
    })

    for (let channel = 0; channel < selectedBuffer.numberOfChannels; channel += 1) {
      fragment.copyToChannel(
        selectedBuffer.getChannelData(channel).slice(startFrame, endFrame),
        channel
      )
    }

    const blob = audioBufferToWav(fragment)
    if (blob.size > MAX_FRAGMENT_SIZE_BYTES) {
      throw new Error('fragment-too-large')
    }

    emit('prepared', blob)
    cleanupPlayer()
  } catch (error) {
    if (error instanceof Error && error.message === 'fragment-too-large') {
      errorMessage.value = 'Готовый WAV-фрагмент больше 15 MiB.'
    } else {
      errorMessage.value = 'Не удалось подготовить аудиофрагмент.'
    }
  }
}

onBeforeUnmount(() => {
  disposed = true
  metadataController?.abort()
  cleanupPlayer()
})
</script>

<template>
  <section class="panel-raised">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
      <div>
        <h3 class="section-title">Аудиофрагмент</h3>
        <p class="muted mt-1 text-sm">MP3, WAV, M4A/AAC, WebM или Ogg, до 5 минут.</p>
      </div>
      <label class="button button-secondary cursor-pointer">
        Выбрать файл
        <input
          class="sr-only"
          type="file"
          :disabled="isProcessing"
          accept=".mp3,.wav,.m4a,.aac,.webm,.ogg,audio/mpeg,audio/wav,audio/mp4,audio/webm,audio/ogg"
          @change="onFileChange"
        />
      </label>
    </div>

    <div ref="waveform" class="waveform mt-5" />

    <div v-if="isReady" class="mt-4 space-y-4">
      <div class="audio-range-fields">
        <div class="audio-time-group">
          <div class="audio-time-field">
            <label><span class="audio-time-caption" aria-hidden="true">Начало</span><span class="sr-only">Начало фрагмента, минуты и секунды</span>
              <input v-model="startText" type="text" inputmode="text" class="audio-time-input" @change="applyRange" />
            </label>
            <div class="audio-time-steps">
              <button type="button" aria-label="Увеличить начало на 0,1 секунды" @click="adjustTime('start', 0.1)">▲</button>
              <button type="button" aria-label="Уменьшить начало на 0,1 секунды" @click="adjustTime('start', -0.1)">▼</button>
            </div>
          </div>
          <span class="muted audio-time-separator" aria-hidden="true">—</span>
          <div class="audio-time-field">
            <label><span class="audio-time-caption" aria-hidden="true">Конец</span><span class="sr-only">Конец фрагмента, минуты и секунды</span>
              <input v-model="endText" type="text" inputmode="text" class="audio-time-input" @change="applyRange" />
            </label>
            <div class="audio-time-steps">
              <button type="button" aria-label="Увеличить конец на 0,1 секунды" @click="adjustTime('end', 0.1)">▲</button>
              <button type="button" aria-label="Уменьшить конец на 0,1 секунды" @click="adjustTime('end', -0.1)">▼</button>
            </div>
          </div>
        </div>
        <p class="muted text-sm">Длительность: <strong>{{ duration.toFixed(2) }} сек.</strong></p>
      </div>
      <p v-if="rangeError" role="alert" class="notice notice-error">{{ rangeError }}</p>
      <div class="flex flex-wrap items-center gap-3">
      <button type="button" class="button button-secondary icon-button" :aria-label="isPlaying ? 'Пауза' : 'Прослушать фрагмент'" @click="togglePlayback">
        <span aria-hidden="true">{{ isPlaying ? '❚❚' : '▶' }}</span>
      </button>
      <button type="button" :disabled="isProcessing" class="button button-primary" @click="prepareFragment">
        Применить фрагмент
      </button>
      </div>
    </div>

    <p v-if="errorMessage" role="alert" class="notice notice-error mt-4">
      {{ errorMessage }}
    </p>
  </section>
</template>
