export const MAX_SOURCE_SIZE_BYTES = 100 * 1024 * 1024
export const MAX_SOURCE_DURATION_SECONDS = 5 * 60
export const FRAGMENT_DURATION_SECONDS = 30
export const MAX_FRAGMENT_SIZE_BYTES = 15 * 1024 * 1024
export const SOURCE_AUDIO_ACCEPT = '.mp3,.wav,.m4a,.aac,.webm,.ogg,audio/mpeg,audio/wav,audio/mp4,audio/webm,audio/ogg'

export function readAudioDuration(file: File, signal: AbortSignal): Promise<number> {
  return new Promise((resolve, reject) => {
    if (signal.aborted) {
      reject(new DOMException('Операция отменена.', 'AbortError'))
      return
    }

    const audio = document.createElement('audio')
    const url = URL.createObjectURL(file)
    const timeout = setTimeout(fail, 15000)

    function cleanup(): void {
      clearTimeout(timeout)
      audio.removeEventListener('loadedmetadata', loaded)
      audio.removeEventListener('error', fail)
      signal.removeEventListener('abort', abort)
      audio.removeAttribute('src')
      audio.load()
      URL.revokeObjectURL(url)
    }

    function fail(): void {
      cleanup()
      reject(new Error('Не удалось определить длительность аудиофайла. Проверьте формат или выберите другой файл.'))
    }

    function abort(): void {
      cleanup()
      reject(new DOMException('Операция отменена.', 'AbortError'))
    }

    function loaded(): void {
      const duration = audio.duration
      if (!Number.isFinite(duration) || duration <= 0) {
        fail()
        return
      }
      cleanup()
      resolve(duration)
    }

    audio.addEventListener('loadedmetadata', loaded)
    audio.addEventListener('error', fail)
    signal.addEventListener('abort', abort, { once: true })
    audio.preload = 'metadata'
    audio.src = url
    audio.load()
  })
}

export function validateSourceFile(file: File, durationSeconds: number): string | null {
  if (file.size > MAX_SOURCE_SIZE_BYTES) {
    return 'Исходный файл больше 100 MiB.'
  }

  if (!Number.isFinite(durationSeconds) || durationSeconds <= 0 || durationSeconds > MAX_SOURCE_DURATION_SECONDS) {
    return 'Длительность исходного файла не должна превышать 5 минут.'
  }

  if (durationSeconds < FRAGMENT_DURATION_SECONDS) {
    return `Длительность исходного файла должна быть не менее ${FRAGMENT_DURATION_SECONDS} секунд.`
  }

  return null
}

export function audioBufferToWav(buffer: AudioBuffer): Blob {
  const channelCount = Math.min(buffer.numberOfChannels, 2)
  const frameCount = buffer.length
  const bytesPerSample = 2
  const blockAlign = channelCount * bytesPerSample
  const dataSize = frameCount * blockAlign
  const arrayBuffer = new ArrayBuffer(44 + dataSize)
  const view = new DataView(arrayBuffer)

  const writeAscii = (offset: number, value: string): void => {
    for (let index = 0; index < value.length; index += 1) {
      view.setUint8(offset + index, value.charCodeAt(index))
    }
  }

  writeAscii(0, 'RIFF')
  view.setUint32(4, 36 + dataSize, true)
  writeAscii(8, 'WAVE')
  writeAscii(12, 'fmt ')
  view.setUint32(16, 16, true)
  view.setUint16(20, 1, true)
  view.setUint16(22, channelCount, true)
  view.setUint32(24, buffer.sampleRate, true)
  view.setUint32(28, buffer.sampleRate * blockAlign, true)
  view.setUint16(32, blockAlign, true)
  view.setUint16(34, 16, true)
  writeAscii(36, 'data')
  view.setUint32(40, dataSize, true)

  let offset = 44
  for (let frame = 0; frame < frameCount; frame += 1) {
    for (let channel = 0; channel < channelCount; channel += 1) {
      const sample = Math.max(-1, Math.min(1, buffer.getChannelData(channel)[frame]))
      view.setInt16(offset, sample < 0 ? sample * 0x8000 : sample * 0x7fff, true)
      offset += bytesPerSample
    }
  }

  return new Blob([arrayBuffer], { type: 'audio/wav' })
}
