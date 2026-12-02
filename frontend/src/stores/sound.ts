import { defineStore } from 'pinia'
import { ref } from 'vue'

const STORAGE_KEY = 'encore-volume'
const LAST_AUDIBLE_STORAGE_KEY = 'encore-last-audible-volume'

export const useSoundStore = defineStore('sound', () => {
  const volume = ref(1)
  const storageError = ref('')
  let lastAudibleVolume = 1

  try {
    const saved = localStorage.getItem(STORAGE_KEY)
    if (saved !== null) {
      const value = Number(saved)
      if (saved.trim() && Number.isFinite(value) && value >= 0 && value <= 1) {
        volume.value = value
        if (value > 0) lastAudibleVolume = value
        else {
          const savedLastAudible = localStorage.getItem(LAST_AUDIBLE_STORAGE_KEY)
          if (savedLastAudible !== null) {
            const lastValue = Number(savedLastAudible)
            if (savedLastAudible.trim() && Number.isFinite(lastValue) && lastValue > 0 && lastValue <= 1) {
              lastAudibleVolume = lastValue
            } else {
              storageError.value = 'Не удалось прочитать сохранённую громкость.'
            }
          }
        }
      } else {
        storageError.value = 'Не удалось прочитать сохранённую громкость.'
      }
    }
  } catch {
    storageError.value = 'Не удалось прочитать сохранённую громкость.'
  }

  function setVolume(value: number): void {
    if (!Number.isFinite(value) || value < 0 || value > 1) {
      throw new RangeError('Громкость должна быть от 0 до 1.')
    }
    volume.value = value
    if (value > 0) lastAudibleVolume = value
    try {
      localStorage.setItem(STORAGE_KEY, String(value))
      localStorage.setItem(LAST_AUDIBLE_STORAGE_KEY, String(lastAudibleVolume))
      storageError.value = ''
    } catch {
      storageError.value = 'Не удалось сохранить громкость в браузере.'
    }
  }

  function toggleMute(): void {
    setVolume(volume.value === 0 ? lastAudibleVolume : 0)
  }

  return { volume, storageError, setVolume, toggleMute }
})
