import { describe, expect, it } from 'vitest'
import {
  MAX_FRAGMENT_DURATION_SECONDS,
  MAX_FRAGMENT_SIZE_BYTES,
  MAX_SOURCE_DURATION_SECONDS,
  MAX_SOURCE_SIZE_BYTES,
  validateSourceFile,
} from './audio'

describe('audio limits', () => {
  it('rejects source files larger than 100 MiB', () => {
    const file = { size: MAX_SOURCE_SIZE_BYTES + 1 } as File

    expect(validateSourceFile(file, 30)).toBe('Исходный файл больше 100 MiB.')
  })

  it('rejects source files longer than 5 minutes', () => {
    const file = new File(['audio'], 'long.wav')

    expect(validateSourceFile(file, MAX_SOURCE_DURATION_SECONDS + 0.01))
      .toBe('Длительность исходного файла не должна превышать 5 минут.')
  })

  it('keeps fragment limits explicit', () => {
    expect(MAX_FRAGMENT_DURATION_SECONDS).toBe(30)
    expect(MAX_FRAGMENT_SIZE_BYTES).toBe(15 * 1024 * 1024)
  })
})
