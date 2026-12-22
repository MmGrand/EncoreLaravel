<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref, watch } from 'vue'
import WaveSurfer from 'wavesurfer.js'
import RegionsPlugin, { type Region } from 'wavesurfer.js/plugins/regions'
import ConfirmDialog from './ConfirmDialog.vue'
import { useConfirm } from '../lib/confirm'
import {
  audioBufferToWav,
  FRAGMENT_DURATION_SECONDS,
  MAX_FRAGMENT_SIZE_BYTES,
  MAX_SOURCE_SIZE_BYTES,
  readAudioDuration,
  SOURCE_AUDIO_ACCEPT,
  validateSourceFile,
} from '../lib/audio'
import { readAudioTags, type AudioTags } from '../lib/audioTags'
import { useSoundStore } from '../stores/sound'
import VolumeControl from './VolumeControl.vue'

const props = defineProps<{ initialFile?: File }>()
const emit = defineEmits<{
  prepared: [audio: Blob]
  fileSelected: [name: string]
  tagsRead: [tags: AudioTags | null]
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
const playbackTime = ref('00:00.0')
const rangeError = ref('')
const { confirmation, requestConfirmation, finish: finishConfirm } = useConfirm()
let wavesurfer: WaveSurfer | null = null
let selection: Region | null = null
let selectionStart = 0
let objectUrl: string | null = null
let audioContext: AudioContext | null = null
let selectedBuffer: AudioBuffer | null = null
let disposed = false
let metadataController: AbortController | null = null

function cleanupPlayer(): void {
  selection = null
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
  playbackTime.value = formatTime(0)
  emit('dirty', false)
}

async function onFileChange(event: Event): Promise<void> {
  if (isProcessing.value) return
  const input = event.target as HTMLInputElement
  const file = input.files?.[0]
  if (!file) return
  input.value = ''
  if (isReady.value && !await requestConfirmation('При замене файла неподтверждённое выделение аудио будет потеряно.', 'Заменить файл')) return
  await loadFile(file)
}

async function loadFile(file: File): Promise<void> {
  if (disposed) return

  errorMessage.value = ''
  cleanupPlayer()
  emit('fileSelected', file.name)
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

    const tags = readAudioTags(file)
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
      cursorColor: styles.getPropertyValue('--wave-progress').trim(),
      cursorWidth: 2,
      height: 120,
    })
    wavesurfer.setVolume(sound.volume)
    wavesurfer.on('play', () => { isPlaying.value = true })
    wavesurfer.on('pause', () => { isPlaying.value = false })
    wavesurfer.on('finish', () => { isPlaying.value = false })
    wavesurfer.on('timeupdate', updatePlaybackTime)
    wavesurfer.on('interaction', (time) => {
      if (!selection || !wavesurfer) return
      const clampedTime = Math.max(selection.start, Math.min(time, selection.end))
      if (clampedTime !== wavesurfer.getCurrentTime()) wavesurfer.setTime(clampedTime)
    })
    const regions = wavesurfer.registerPlugin(RegionsPlugin.create())

    await wavesurfer.load(objectUrl)
    const sourceTags = await tags
    if (disposed) return
    emit('tagsRead', sourceTags)

    selection = regions.addRegion({
      start: 0,
      end: FRAGMENT_DURATION_SECONDS,
      drag: true,
      resize: false,
      color: styles.getPropertyValue('--wave-region').trim(),
    })
    updateRange(selection.start, selection.end)
    regions.on('region-update', (updated) => {
      if (updated === selection && selectedBuffer) {
        moveSelection(Math.min(updated.start, selectedBuffer.duration - FRAGMENT_DURATION_SECONDS))
      }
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
  selectionStart = start
  startText.value = formatTime(start)
  endText.value = formatTime(end)
  rangeError.value = ''
}

function moveSelection(start: number): void {
  if (!selection) return
  const end = start + FRAGMENT_DURATION_SECONDS
  if (selection.start !== start || Math.abs(selection.end - end) > 1e-7) {
    selection.setOptions({ start, end })
  }
  const moved = selection.start !== selectionStart
  updateRange(selection.start, selection.end)
  if (moved) wavesurfer?.setTime(selection.start)
}

function updatePlaybackTime(time: number): void {
  playbackTime.value = formatTime(time)
  if (!wavesurfer?.isPlaying() || !selection || time < selection.end) return

  wavesurfer.pause()
  if (time > selection.end) wavesurfer.setTime(selection.end)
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
  if (!selection || !selectedBuffer) return false
  if (startText.value === formatTime(selectionStart)) {
    rangeError.value = ''
    return true
  }

  const start = parseTime(startText.value)
  if (start === null || start + FRAGMENT_DURATION_SECONDS > selectedBuffer.duration) {
    rangeError.value = `Укажите начало в формате мм:сс.д так, чтобы ${FRAGMENT_DURATION_SECONDS}-секундный фрагмент помещался внутри файла.`
    return false
  }
  moveSelection(start)
  return true
}

function adjustTime(delta: number): void {
  const value = parseTime(startText.value)
  if (value === null || value + delta < 0) {
    rangeError.value = 'Укажите корректное время в формате мм:сс.д.'
    return
  }
  startText.value = formatTime(Math.round((value + delta) * 1000) / 1000)
  applyRange()
}

async function togglePlayback(): Promise<void> {
  const player = wavesurfer
  if (!player || !isReady.value) return
  if (player.isPlaying()) {
    player.pause()
    return
  }
  if (!applyRange() || !selection) return

  const currentTime = player.getCurrentTime()
  const start = currentTime >= selection.start && currentTime < selection.end
    ? currentTime
    : selection.start

  try {
    await player.play(start)
  } catch {
    if (player === wavesurfer) errorMessage.value = 'Не удалось воспроизвести аудиофрагмент.'
  }
}

function onPlaybackShortcut(event: KeyboardEvent): void {
  if (event.code !== 'Space' && event.key !== ' ') return
  if (!isReady.value || isProcessing.value || event.defaultPrevented || event.isComposing ||
      event.altKey || event.ctrlKey || event.metaKey || event.shiftKey) return
  if (document.querySelector('dialog[open], [role="dialog"][aria-modal="true"]')) return
  const interactive = 'input, textarea, select, button, a[href], summary, label, [role="button"], [role="slider"], [role="textbox"]'
  if (event.composedPath().some((target) =>
    target instanceof Element && (target.matches(interactive) ||
      (target instanceof HTMLElement && target.isContentEditable)))) return

  event.preventDefault()
  if (!event.repeat) void togglePlayback()
}

watch(() => sound.volume, (value) => wavesurfer?.setVolume(value))

function prepareFragment(): void {
  if (!selectedBuffer) return

  if (!applyRange() || !selection) return

  errorMessage.value = ''
  try {
    const sampleRate = selectedBuffer.sampleRate
    const startFrame = Math.floor(selection.start * sampleRate)
    const frameCount = sampleRate * FRAGMENT_DURATION_SECONDS
    const endFrame = startFrame + frameCount
    if (endFrame > selectedBuffer.length) {
      errorMessage.value = `${FRAGMENT_DURATION_SECONDS}-секундный фрагмент не помещается внутри файла.`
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

onMounted(() => {
  window.addEventListener('keydown', onPlaybackShortcut)
  if (props.initialFile) void loadFile(props.initialFile)
})

onBeforeUnmount(() => {
  window.removeEventListener('keydown', onPlaybackShortcut)
  disposed = true
  metadataController?.abort()
  cleanupPlayer()
})
</script>

<template>
  <section class="panel">
    <ConfirmDialog v-if="confirmation" v-bind="confirmation" @resolve="finishConfirm" />
    <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
      <div>
        <h2 class="section-title">Аудиофрагмент</h2>
        <p v-if="!isReady && !isProcessing" class="muted mt-1 text-sm">MP3, WAV, M4A/AAC, WebM или Ogg, от {{ FRAGMENT_DURATION_SECONDS }} секунд до 5 минут.</p>
      </div>
      <label class="button button-secondary cursor-pointer">
        Выбрать файл
        <input
          class="sr-only"
          type="file"
          :disabled="isProcessing"
          :accept="SOURCE_AUDIO_ACCEPT"
          @change="onFileChange"
        />
      </label>
    </div>

    <div v-if="isProcessing" role="status" class="muted mt-4 text-sm">Загрузка аудио…</div>
    <div v-show="isProcessing || isReady" class="mt-5 space-y-2">
      <div v-if="isReady" class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1 text-sm">
        <p class="muted">Позиция <span class="ml-1 font-semibold tabular-nums text-(--text)">{{ playbackTime }}</span></p>
        <p class="muted">Длительность <strong class="ml-1 text-(--text)">{{ FRAGMENT_DURATION_SECONDS }} сек.</strong></p>
      </div>
      <div ref="waveform" class="waveform" />
    </div>

    <div v-if="isReady" class="mt-4 space-y-4">
      <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
        <div class="audio-time-group">
          <div class="audio-time-field">
            <label><span class="audio-time-caption" aria-hidden="true">Начало</span><span class="sr-only">Начало фрагмента, минуты и секунды</span>
              <input v-model="startText" type="text" inputmode="text" class="audio-time-input" @change="applyRange" />
            </label>
            <div class="audio-time-steps">
              <button type="button" aria-label="Увеличить начало на 0,1 секунды" @click="adjustTime(0.1)">▲</button>
              <button type="button" aria-label="Уменьшить начало на 0,1 секунды" @click="adjustTime(-0.1)">▼</button>
            </div>
          </div>
          <span class="muted audio-time-separator" aria-hidden="true">—</span>
          <div class="audio-time-field">
            <div>
              <span class="audio-time-caption">Конец</span>
              <output class="audio-time-input" aria-label="Конец фрагмента, минуты и секунды">{{ endText }}</output>
            </div>
          </div>
        </div>
        <p class="muted text-xs">Перетащите выделение, чтобы сменить фрагмент.</p>
      </div>
      <p v-if="rangeError" role="alert" class="notice notice-error">{{ rangeError }}</p>
      <div class="flex flex-wrap items-center gap-3">
        <button type="button" class="button button-secondary icon-button" :aria-label="isPlaying ? 'Пауза' : 'Прослушать фрагмент'" aria-keyshortcuts="Space" @click="togglePlayback">
          <span aria-hidden="true">{{ isPlaying ? '❚❚' : '▶' }}</span>
        </button>
        <button type="button" :disabled="isProcessing" class="button button-primary" @click="prepareFragment">
          Применить фрагмент
        </button>
        <VolumeControl />
        <p class="muted basis-full text-xs"><kbd>Пробел</kbd> · воспроизвести или поставить на паузу</p>
      </div>
    </div>

    <p v-if="errorMessage" role="alert" class="notice notice-error mt-4">
      {{ errorMessage }}
    </p>
  </section>
</template>
