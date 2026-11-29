<script setup lang="ts">
import axios from 'axios'
import { onBeforeUnmount, ref } from 'vue'
import WaveSurfer from 'wavesurfer.js'
import RegionsPlugin from 'wavesurfer.js/plugins/regions'
import { api } from '../lib/api'
import {
  audioBufferToWav,
  MAX_FRAGMENT_DURATION_SECONDS,
  MAX_FRAGMENT_SIZE_BYTES,
  validateSourceFile,
} from '../lib/audio'

const emit = defineEmits<{
  uploaded: [objectKey: string]
}>()

const waveform = ref<HTMLDivElement | null>(null)
const errorMessage = ref('')
const isReady = ref(false)
const isProcessing = ref(false)
let wavesurfer: WaveSurfer | null = null
let regions: ReturnType<typeof RegionsPlugin.create> | null = null
let regionId: string | null = null
let objectUrl: string | null = null
let audioContext: AudioContext | null = null
let selectedBuffer: AudioBuffer | null = null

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
}

async function onFileChange(event: Event): Promise<void> {
  const file = (event.target as HTMLInputElement).files?.[0]
  if (!file) return

  errorMessage.value = ''
  cleanupPlayer()

  try {
    objectUrl = URL.createObjectURL(file)
    audioContext = new AudioContext()
    const decoded = await file.arrayBuffer()
    selectedBuffer = await audioContext.decodeAudioData(decoded)

    const validationError = validateSourceFile(file, selectedBuffer.duration)
    if (validationError) {
      cleanupPlayer()
      errorMessage.value = validationError
      return
    }

    wavesurfer = WaveSurfer.create({
      container: waveform.value!,
      waveColor: '#c4b5fd',
      progressColor: '#7c3aed',
      height: 120,
    })
    regions = wavesurfer.registerPlugin(RegionsPlugin.create())

    await wavesurfer.load(objectUrl)
    isReady.value = true

    const end = Math.min(selectedBuffer.duration, MAX_FRAGMENT_DURATION_SECONDS)
    const region = regions.addRegion({
      start: 0,
      end,
      drag: true,
      resize: true,
      color: 'rgba(124, 58, 237, 0.18)',
    })
    regionId = region.id
  } catch {
    cleanupPlayer()
    errorMessage.value = 'Не удалось декодировать аудиофайл. Проверьте формат или повреждение файла.'
  }
}

function getRegionRange(): { start: number; end: number } | null {
  if (!regions || !regionId) return null
  const region = regions.getRegions().find((item) => item.id === regionId)
  return region ? { start: region.start, end: region.end } : null
}

function playFragment(): void {
  const range = getRegionRange()
  if (!range || !wavesurfer) return
  void wavesurfer.play(range.start, range.end)
}

async function trimAndUpload(): Promise<void> {
  if (!selectedBuffer) return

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
  isProcessing.value = true

  try {
    const sampleRate = selectedBuffer.sampleRate
    const startFrame = Math.floor(range.start * sampleRate)
    const endFrame = Math.min(selectedBuffer.length, Math.ceil(range.end * sampleRate))
    const frameCount = Math.max(0, endFrame - startFrame)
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

    const uploadResponse = await api.post<{
      data: {
        upload_url: string
        object_key: string
        headers: Record<string, string>
        expires_at: string
      }
    }>('/audio/upload-url', {
      size: blob.size,
      mime_type: 'audio/wav',
    })

    const upload = uploadResponse.data.data
    await fetch(upload.upload_url, {
      method: 'PUT',
      body: blob,
      headers: upload.headers,
    }).then((response) => {
      if (!response.ok) {
        throw new Error(`upload-failed:${response.status}`)
      }
    })

    emit('uploaded', upload.object_key)
  } catch (error) {
    if (error instanceof Error && error.message === 'fragment-too-large') {
      errorMessage.value = 'Готовый WAV-фрагмент больше 15 MiB.'
    } else if (axios.isAxiosError(error)) {
      errorMessage.value = 'Сервер отклонил загрузку аудио. Проверьте размер и формат.'
    } else {
      errorMessage.value = 'Не удалось загрузить аудиофрагмент в хранилище.'
    }
  } finally {
    isProcessing.value = false
  }
}

onBeforeUnmount(cleanupPlayer)
</script>

<template>
  <section class="rounded-2xl border border-slate-200 bg-white p-5">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
      <div>
        <h2 class="text-lg font-semibold text-slate-950">Аудиофрагмент</h2>
        <p class="mt-1 text-sm text-slate-500">MP3, WAV, M4A/AAC, WebM или Ogg, до 5 минут.</p>
      </div>
      <label class="inline-flex cursor-pointer items-center justify-center rounded-xl border border-violet-200 px-4 py-2 text-sm font-semibold text-violet-700 hover:border-violet-400">
        Выбрать файл
        <input
          class="sr-only"
          type="file"
          accept=".mp3,.wav,.m4a,.aac,.webm,.ogg,audio/mpeg,audio/wav,audio/mp4,audio/webm,audio/ogg"
          @change="onFileChange"
        />
      </label>
    </div>

    <div ref="waveform" class="mt-5 min-h-30 rounded-xl bg-slate-50" />

    <div v-if="isReady" class="mt-4 flex flex-wrap gap-3">
      <button type="button" class="rounded-xl border border-slate-200 px-4 py-2 text-sm font-semibold text-slate-700" @click="playFragment">
        Прослушать фрагмент
      </button>
      <button type="button" :disabled="isProcessing" class="rounded-xl bg-violet-700 px-4 py-2 text-sm font-semibold text-white disabled:opacity-60" @click="trimAndUpload">
        {{ isProcessing ? 'Загрузка…' : 'Обрезать и сохранить' }}
      </button>
    </div>

    <p v-if="errorMessage" role="alert" class="mt-4 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700">
      {{ errorMessage }}
    </p>
  </section>
</template>
