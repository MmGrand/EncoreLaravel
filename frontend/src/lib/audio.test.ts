// @vitest-environment happy-dom
import { afterEach, describe, expect, it, vi } from 'vitest'
import {
  MAX_SOURCE_DURATION_SECONDS,
  MAX_SOURCE_SIZE_BYTES,
  readAudioDuration,
  validateSourceFile,
} from './audio'

afterEach(() => {
  vi.restoreAllMocks()
  vi.useRealTimers()
})

describe('audio metadata', () => {
  function startRead() {
    const create = vi.spyOn(document, 'createElement')
    const load = vi.spyOn(HTMLMediaElement.prototype, 'load').mockImplementation(() => {})
    vi.spyOn(URL, 'createObjectURL').mockReturnValue('blob:metadata')
    const revoke = vi.spyOn(URL, 'revokeObjectURL').mockImplementation(() => {})
    const controller = new AbortController()
    const result = readAudioDuration(new File(['audio'], 'audio.wav'), controller.signal)
    const audio = create.mock.results[0]!.value as HTMLAudioElement
    return { audio, controller, result, load, revoke }
  }

  it('returns metadata duration and releases the temporary media resources', async () => {
    const { audio, result, load, revoke } = startRead()
    Object.defineProperty(audio, 'duration', { value: 300 })
    audio.dispatchEvent(new Event('loadedmetadata'))
    await expect(result).resolves.toBe(300)
    expect(audio.getAttribute('src')).toBeNull()
    expect(load).toHaveBeenCalledTimes(2)
    expect(revoke).toHaveBeenCalledOnce()
    expect(revoke).toHaveBeenCalledWith('blob:metadata')
  })

  it.each([NaN, Infinity, 0, -1])('rejects invalid metadata duration %s', async (duration) => {
    const { audio, result, revoke } = startRead()
    Object.defineProperty(audio, 'duration', { value: duration })
    audio.dispatchEvent(new Event('loadedmetadata'))
    await expect(result).rejects.toThrow('Не удалось определить длительность')
    expect(revoke).toHaveBeenCalledOnce()
  })

  it('rejects media errors and releases the object URL', async () => {
    const { audio, result, revoke } = startRead()
    audio.dispatchEvent(new Event('error'))
    await expect(result).rejects.toThrow('Не удалось определить длительность')
    expect(revoke).toHaveBeenCalledOnce()
  })

  it('rejects stalled metadata loading and releases the object URL', async () => {
    vi.useFakeTimers()
    const { result, revoke } = startRead()
    const rejection = expect(result).rejects.toThrow('Не удалось определить длительность')
    await vi.advanceTimersByTimeAsync(15000)
    await rejection
    expect(revoke).toHaveBeenCalledOnce()
  })

  it('cancels metadata loading and releases the object URL', async () => {
    const { controller, result, revoke } = startRead()
    controller.abort()
    await expect(result).rejects.toMatchObject({ name: 'AbortError' })
    expect(revoke).toHaveBeenCalledOnce()
  })
})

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

  it('rejects source files shorter than 30 seconds and accepts the boundary', () => {
    const file = new File(['audio'], 'short.wav')
    expect(validateSourceFile(file, 29.999)).toBe('Длительность исходного файла должна быть не менее 30 секунд.')
    expect(validateSourceFile(file, 30)).toBeNull()
  })
})
