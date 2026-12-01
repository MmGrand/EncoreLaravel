import { defineStore } from 'pinia'
import { ref } from 'vue'

const STORAGE_KEY = 'encore-volume'

export const useSoundStore = defineStore('sound', () => {
  const volume = ref(1)
  const storageError = ref('')

  try {
    const saved = localStorage.getItem(STORAGE_KEY)
    if (saved !== null) {
      const value = Number(saved)
      if (saved.trim() && Number.isFinite(value) && value >= 0 && value <= 1) {
        volume.value = value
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
    try {
      localStorage.setItem(STORAGE_KEY, String(value))
      storageError.value = ''
    } catch {
      storageError.value = 'Не удалось сохранить громкость в браузере.'
    }
  }

  return { volume, storageError, setVolume }
})
