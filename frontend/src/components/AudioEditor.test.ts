// @vitest-environment happy-dom
import { createApp, nextTick, type App } from 'vue'
import { createPinia, setActivePinia } from 'pinia'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { useSoundStore } from '../stores/sound'
import AudioEditor from './AudioEditor.vue'

const mocks = vi.hoisted(() => {
  const state = {
    playing: false,
    currentTime: 0,
    events: {} as Record<string, (...args: number[]) => void>,
  }
  const readAudioDuration = vi.fn<(file: File, signal: AbortSignal) => Promise<number>>()
  const region = {
    id: 'selection', start: 0, end: 20,
    setOptions: vi.fn((options: { start: number; end: number }) => {
      region.start = options.start
      region.end = options.end
    }),
  }
  const regionEvents: Record<string, (item: typeof region) => void> = {}
  const regions = {
    addRegion: vi.fn((options: { start: number; end: number }) => {
      region.start = options.start
      region.end = options.end
      return region
    }),
    getRegions: vi.fn(() => [region]),
    on: vi.fn((name: string, callback: (item: typeof region) => void) => { regionEvents[name] = callback }),
  }
  const player = {
    registerPlugin: vi.fn(() => regions),
    setVolume: vi.fn(),
    on: vi.fn((name: string, callback: (...args: number[]) => void) => {
      state.events[name] = callback
    }),
    load: vi.fn(async () => {}),
    destroy: vi.fn(),
    isPlaying: vi.fn(() => state.playing),
    getCurrentTime: vi.fn(() => state.currentTime),
    play: vi.fn(async (start: number) => {
      state.currentTime = start
      state.playing = true
      state.events.play?.()
    }),
    pause: vi.fn(() => {
      state.playing = false
      state.events.pause?.()
    }),
  }
  return { state, region, regionEvents, regions, player, readAudioDuration }
})

vi.mock('wavesurfer.js', () => ({ default: { create: () => mocks.player } }))
vi.mock('wavesurfer.js/plugins/regions', () => ({ default: { create: () => mocks.regions } }))
vi.mock('../lib/audio', async (importOriginal) => ({
  ...await importOriginal<typeof import('../lib/audio')>(),
  readAudioDuration: mocks.readAudioDuration,
}))

let app: App
let container: HTMLDivElement

async function chooseFile(): Promise<void> {
  const input = container.querySelector<HTMLInputElement>('input[type="file"]')!
  const files = new DataTransfer()
  files.items.add(new File(['audio'], 'audio.wav', { type: 'audio/wav' }))
  input.files = files.files
  input.dispatchEvent(new Event('change', { bubbles: true }))
  await vi.waitFor(() => {
    expect(container.querySelector('button[aria-label="Прослушать фрагмент"]')).not.toBeNull()
  })
}

beforeEach(() => {
  vi.clearAllMocks()
  mocks.state.playing = false
  mocks.state.currentTime = 0
  mocks.state.events = {}
  mocks.region.start = 0
  mocks.region.end = 20
  mocks.readAudioDuration.mockReset().mockResolvedValue(60)
  localStorage.clear()
  const pinia = createPinia()
  setActivePinia(pinia)
  vi.stubGlobal('confirm', vi.fn(() => true))
  vi.stubGlobal('AudioContext', class {
    decodeAudioData(): Promise<{ duration: number }> {
      return Promise.resolve({ duration: 60 })
    }

    close(): Promise<void> {
      return Promise.resolve()
    }
  })
  vi.spyOn(URL, 'createObjectURL').mockReturnValue('blob:test-audio')
  vi.spyOn(URL, 'revokeObjectURL').mockImplementation(() => {})
  container = document.createElement('div')
  document.body.appendChild(container)
  app = createApp(AudioEditor)
  app.use(pinia)
  app.mount(container)
})

afterEach(() => {
  app.unmount()
  container.remove()
  vi.restoreAllMocks()
  vi.unstubAllGlobals()
})

describe('audio preview', () => {
  it('selects the first 20 seconds by default while allowing up to 30 seconds', async () => {
    await chooseFile()
    expect(mocks.regions.addRegion).toHaveBeenCalledWith(expect.objectContaining({
      start: 0, end: 20, maxLength: 30,
    }))
    const end = container.querySelectorAll<HTMLInputElement>('.audio-time-input')[1]!
    expect(end.value).toBe('00:20.0')
    end.value = '00:30.0'
    end.dispatchEvent(new Event('input', { bubbles: true }))
    end.dispatchEvent(new Event('change', { bubbles: true }))
    await nextTick()
    expect(mocks.region.end).toBe(30)
  })

  it('selects the whole file when it is shorter than 20 seconds', async () => {
    vi.spyOn(AudioContext.prototype, 'decodeAudioData').mockResolvedValue({ duration: 12 } as AudioBuffer)
    await chooseFile()
    expect(mocks.regions.addRegion).toHaveBeenCalledWith(expect.objectContaining({ start: 0, end: 12 }))
    expect(container.querySelectorAll<HTMLInputElement>('.audio-time-input')[1]?.value).toBe('00:12.0')
  })

  it('rejects oversized files before decoding', async () => {
    const decode = vi.spyOn(AudioContext.prototype, 'decodeAudioData')
    const input = container.querySelector<HTMLInputElement>('input[type="file"]')!
    const file = new File(['audio'], 'large.wav', { type: 'audio/wav' })
    Object.defineProperty(file, 'size', { value: 100 * 1024 * 1024 + 1 })
    const files = new DataTransfer()
    files.items.add(file)
    input.files = files.files
    input.dispatchEvent(new Event('change', { bubbles: true }))
    await nextTick()
    expect(container.textContent).toContain('Исходный файл больше 100 MiB')
    expect(decode).not.toHaveBeenCalled()
    expect(mocks.readAudioDuration).not.toHaveBeenCalled()
  })

  it('rejects audio longer than five minutes before reading or decoding it', async () => {
    mocks.readAudioDuration.mockResolvedValue(300.01)
    const decode = vi.spyOn(AudioContext.prototype, 'decodeAudioData')
    const file = new File(['audio'], 'long.wav', { type: 'audio/wav' })
    const read = vi.spyOn(file, 'arrayBuffer')
    const files = new DataTransfer()
    files.items.add(file)
    const input = container.querySelector<HTMLInputElement>('input[type="file"]')!
    input.files = files.files
    input.dispatchEvent(new Event('change', { bubbles: true }))
    await vi.waitFor(() => expect(container.textContent).toContain('не должна превышать 5 минут'))
    expect(read).not.toHaveBeenCalled()
    expect(decode).not.toHaveBeenCalled()
  })

  it('accepts a source duration of exactly five minutes', async () => {
    mocks.readAudioDuration.mockResolvedValue(300)
    await chooseFile()
    expect(mocks.player.load).toHaveBeenCalled()
  })

  it('does not decode when metadata cannot be read', async () => {
    mocks.readAudioDuration.mockRejectedValue(new Error('Не удалось определить длительность аудиофайла.'))
    const decode = vi.spyOn(AudioContext.prototype, 'decodeAudioData')
    const file = new File(['audio'], 'unknown.wav', { type: 'audio/wav' })
    const read = vi.spyOn(file, 'arrayBuffer')
    const files = new DataTransfer()
    files.items.add(file)
    const input = container.querySelector<HTMLInputElement>('input[type="file"]')!
    input.files = files.files
    input.dispatchEvent(new Event('change', { bubbles: true }))
    await vi.waitFor(() => expect(container.textContent).toContain('Не удалось определить длительность'))
    expect(read).not.toHaveBeenCalled()
    expect(decode).not.toHaveBeenCalled()
  })

  it('rejects decoded audio that exceeds the limit despite valid metadata', async () => {
    vi.spyOn(AudioContext.prototype, 'decodeAudioData').mockResolvedValue({ duration: 301 } as AudioBuffer)
    const files = new DataTransfer()
    files.items.add(new File(['audio'], 'audio.wav', { type: 'audio/wav' }))
    const input = container.querySelector<HTMLInputElement>('input[type="file"]')!
    input.files = files.files
    input.dispatchEvent(new Event('change', { bubbles: true }))
    await vi.waitFor(() => expect(container.textContent).toContain('не должна превышать 5 минут'))
    expect(mocks.player.load).not.toHaveBeenCalled()
    expect(URL.revokeObjectURL).toHaveBeenCalledWith('blob:test-audio')
  })

  it('cancels metadata loading when unmounted', async () => {
    let signal: AbortSignal | undefined
    mocks.readAudioDuration.mockImplementation((_file, currentSignal) => {
      signal = currentSignal
      return new Promise((_resolve, reject) => {
        currentSignal.addEventListener('abort', () => reject(new DOMException('Aborted', 'AbortError')))
      })
    })
    const decode = vi.spyOn(AudioContext.prototype, 'decodeAudioData')
    const files = new DataTransfer()
    files.items.add(new File(['audio'], 'audio.wav', { type: 'audio/wav' }))
    const input = container.querySelector<HTMLInputElement>('input[type="file"]')!
    input.files = files.files
    input.dispatchEvent(new Event('change', { bubbles: true }))
    app.unmount()
    await nextTick()
    expect(signal?.aborted).toBe(true)
    expect(decode).not.toHaveBeenCalled()
  })

  it('pauses, resumes at the same position, and stops at the selection end', async () => {
    await chooseFile()
    const button = container.querySelector<HTMLButtonElement>('button[aria-label="Прослушать фрагмент"]')!

    button.click()
    await nextTick()
    expect(mocks.player.play).toHaveBeenLastCalledWith(0, 20)
    expect(button.getAttribute('aria-label')).toBe('Пауза')

    mocks.state.currentTime = 5
    button.click()
    await nextTick()
    expect(mocks.player.pause).toHaveBeenCalledOnce()
    expect(button.getAttribute('aria-label')).toBe('Прослушать фрагмент')

    button.click()
    await nextTick()
    expect(mocks.player.play).toHaveBeenLastCalledWith(5, 20)

    mocks.state.currentTime = 20
    mocks.state.events.timeupdate?.(20)
    await nextTick()
    expect(mocks.player.pause).toHaveBeenCalledTimes(2)
    expect(button.getAttribute('aria-label')).toBe('Прослушать фрагмент')

    button.click()
    await nextTick()
    expect(mocks.player.play).toHaveBeenLastCalledWith(0, 20)
  })

  it('uses the shared volume and keeps it when selecting another file', async () => {
    await chooseFile()
    useSoundStore().setVolume(0.35)
    await nextTick()
    expect(mocks.player.setVolume).toHaveBeenLastCalledWith(0.35)

    await chooseFile()
    expect(mocks.player.setVolume).toHaveBeenLastCalledWith(0.35)
  })

  it('updates duration when the selection moves and validates exact boundaries', async () => {
    await chooseFile()
    mocks.region.start = 10
    mocks.region.end = 25
    mocks.regionEvents['region-update']?.(mocks.region)
    await nextTick()
    expect(container.textContent).toContain('15.00 сек.')
    const fields = container.querySelectorAll<HTMLInputElement>('.audio-time-input')
    expect(fields[0]?.value).toBe('00:10.0')
    expect(fields[1]?.value).toBe('00:25.0')
    fields[1]!.value = '00:50.0'
    fields[1]!.dispatchEvent(new Event('input', { bubbles: true }))
    fields[1]!.dispatchEvent(new Event('change', { bubbles: true }))
    await nextTick()
    expect(container.textContent).toContain('не более 30 секунд')
    expect(mocks.region.end).toBe(25)
    fields[1]!.value = '00:20.0'
    fields[1]!.dispatchEvent(new Event('input', { bubbles: true }))
    fields[1]!.dispatchEvent(new Event('change', { bubbles: true }))
    await nextTick()
    expect(mocks.region.end).toBe(20)
    expect(container.textContent).toContain('10.00 сек.')
  })

  it('can pause playback even when a boundary field is invalid', async () => {
    await chooseFile()
    const button = container.querySelector<HTMLButtonElement>('button[aria-label="Прослушать фрагмент"]')!
    button.click()
    await nextTick()
    const end = container.querySelectorAll<HTMLInputElement>('.audio-time-input')[1]!
    end.value = '01:00.0'
    end.dispatchEvent(new Event('input', { bubbles: true }))
    await nextTick()
    button.click()
    expect(mocks.player.pause).toHaveBeenCalledOnce()
  })

  it('validates time format and adjusts the selection in tenths of a second', async () => {
    await chooseFile()
    const fields = container.querySelectorAll<HTMLInputElement>('.audio-time-input')
    fields[1]!.value = '00:60.0'
    fields[1]!.dispatchEvent(new Event('input', { bubbles: true }))
    fields[1]!.dispatchEvent(new Event('change', { bubbles: true }))
    await nextTick()
    expect(container.textContent).toContain('формате мм:сс.д')
    expect(mocks.region.end).toBe(20)
    fields[1]!.value = '00:20.125'
    fields[1]!.dispatchEvent(new Event('input', { bubbles: true }))
    fields[1]!.dispatchEvent(new Event('change', { bubbles: true }))
    await nextTick()
    expect(mocks.region.end).toBe(20.125)
    container.querySelector<HTMLButtonElement>('button[aria-label="Увеличить конец на 0,1 секунды"]')!.click()
    await nextTick()
    expect(mocks.region.end).toBe(20.225)
    expect(fields[1]!.value).toBe('00:20.225')
  })
})
