// @vitest-environment happy-dom
import { createApp, nextTick, type App } from 'vue'
import { createPinia, setActivePinia } from 'pinia'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import AudioEditor from './AudioEditor.vue'

const mocks = vi.hoisted(() => {
  const state = {
    playing: false,
    currentTime: 0,
    events: {} as Record<string, (...args: number[]) => void>,
  }
  const readAudioDuration = vi.fn<(file: File, signal: AbortSignal) => Promise<number>>()
  const prepared = vi.fn<(audio: Blob) => void>()
  const fileSelected = vi.fn<(name: string) => void>()
  const region = {
    id: 'selection', start: 0, end: 30,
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
    setTime: vi.fn((time: number) => {
      state.currentTime = time
      state.events.timeupdate?.(time)
    }),
    play: vi.fn(async (start: number) => {
      player.setTime(start)
      state.playing = true
      state.events.play?.()
    }),
    pause: vi.fn(() => {
      state.playing = false
      state.events.pause?.()
    }),
  }
  return { state, region, regionEvents, regions, player, readAudioDuration, prepared, fileSelected }
})

vi.mock('wavesurfer.js', () => ({ default: { create: () => mocks.player } }))
vi.mock('wavesurfer.js/plugins/regions', () => ({ default: { create: () => mocks.regions } }))
vi.mock('../lib/audio', async (importOriginal) => ({
  ...await importOriginal<typeof import('../lib/audio')>(),
  readAudioDuration: mocks.readAudioDuration,
}))

let app: App
let container: HTMLDivElement

function selectFile(): void {
  const input = container.querySelector<HTMLInputElement>('input[type="file"]')!
  const files = new DataTransfer()
  files.items.add(new File(['audio'], 'audio.wav', { type: 'audio/wav' }))
  input.files = files.files
  input.dispatchEvent(new Event('change', { bubbles: true }))
}

async function chooseFile(): Promise<void> {
  selectFile()
  await vi.waitFor(() => {
    expect(container.querySelector('button[aria-label="Прослушать фрагмент"]')).not.toBeNull()
  })
}

function pressSpace(target: EventTarget = document.body, repeat = false): KeyboardEvent {
  const event = new KeyboardEvent('keydown', { key: ' ', code: 'Space', bubbles: true, cancelable: true, repeat })
  target.dispatchEvent(event)
  return event
}

beforeEach(() => {
  vi.clearAllMocks()
  mocks.state.playing = false
  mocks.state.currentTime = 0
  mocks.state.events = {}
  mocks.region.start = 0
  mocks.region.end = 30
  mocks.readAudioDuration.mockReset().mockResolvedValue(60)
  localStorage.clear()
  const pinia = createPinia()
  setActivePinia(pinia)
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
  app = createApp(AudioEditor, { onPrepared: mocks.prepared, onFileSelected: mocks.fileSelected })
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
  it('tries the supplied source on open and can load a replacement after an error', async () => {
    const source = new File(['damaged'], 'damaged.wav', { type: 'audio/wav' })
    mocks.readAudioDuration.mockRejectedValueOnce(new Error('Не удалось определить длительность аудиофайла.'))
    app.unmount()
    app = createApp(AudioEditor, { initialFile: source })
    app.use(createPinia())
    app.mount(container)

    await vi.waitFor(() => expect(container.querySelector('[role="alert"]')?.textContent).toContain('Не удалось определить длительность'))
    expect(mocks.readAudioDuration).toHaveBeenCalledWith(source, expect.any(AbortSignal))
    expect(mocks.player.load).not.toHaveBeenCalled()
    await chooseFile()
    expect(container.querySelector('[role="alert"]')).toBeNull()
    expect(mocks.player.load).toHaveBeenCalledOnce()
  })

  it('keeps the existing selection when replacing the file is cancelled', async () => {
    await chooseFile()
    selectFile()
    await nextTick()
    expect(document.querySelector('dialog')?.textContent).toContain('выделение аудио будет потеряно')
    document.querySelector<HTMLButtonElement>('dialog button')!.click()
    await nextTick()
    expect(mocks.player.destroy).not.toHaveBeenCalled()
    expect(mocks.readAudioDuration).toHaveBeenCalledTimes(1)
    expect(mocks.fileSelected).toHaveBeenCalledExactlyOnceWith('audio.wav')
    expect(container.querySelector('button[aria-label="Прослушать фрагмент"]')).not.toBeNull()
  })

  it('loads the replacement only after confirmation', async () => {
    await chooseFile()
    selectFile()
    await nextTick()
    document.querySelectorAll<HTMLButtonElement>('dialog button')[1]!.click()
    await vi.waitFor(() => expect(mocks.readAudioDuration).toHaveBeenCalledTimes(2))
    expect(mocks.player.destroy).toHaveBeenCalled()
  })
  it('selects a fixed 30-second region that can be moved but not resized', async () => {
    await chooseFile()
    expect(mocks.regions.addRegion).toHaveBeenCalledWith(expect.objectContaining({
      start: 0, end: 30, drag: true, resize: false,
    }))
    expect(container.querySelector<HTMLInputElement>('.audio-time-input')?.value).toBe('00:00.0')
    expect(container.querySelector('output')?.textContent).toBe('00:30.0')
    expect(container.querySelectorAll('input.audio-time-input')).toHaveLength(1)
  })

  it('rejects a source shorter than 30 seconds before decoding', async () => {
    mocks.readAudioDuration.mockResolvedValue(29.999)
    const decode = vi.spyOn(AudioContext.prototype, 'decodeAudioData')
    selectFile()
    await vi.waitFor(() => expect(container.textContent).toContain('не менее 30 секунд'))
    expect(decode).not.toHaveBeenCalled()
    expect(mocks.regions.addRegion).not.toHaveBeenCalled()
  })

  it('rejects a decoded source shorter than 30 seconds despite valid metadata', async () => {
    vi.spyOn(AudioContext.prototype, 'decodeAudioData').mockResolvedValue({ duration: 29.999 } as AudioBuffer)
    selectFile()
    await vi.waitFor(() => expect(container.textContent).toContain('не менее 30 секунд'))
    expect(mocks.regions.addRegion).not.toHaveBeenCalled()
  })

  it('accepts a source of exactly 30 seconds', async () => {
    mocks.readAudioDuration.mockResolvedValue(30)
    vi.spyOn(AudioContext.prototype, 'decodeAudioData').mockResolvedValue({ duration: 30 } as AudioBuffer)
    await chooseFile()
    expect(mocks.region.end).toBe(30)
  })

  it('encodes exactly 30 seconds when selecting a fractional start', async () => {
    const source: AudioBuffer = {
      duration: 60, sampleRate: 100, length: 6000, numberOfChannels: 1,
      getChannelData: () => new Float32Array(6000),
      copyFromChannel: () => {},
      copyToChannel: () => {},
    }
    vi.spyOn(AudioContext.prototype, 'decodeAudioData').mockResolvedValue(source)
    vi.stubGlobal('AudioBuffer', class {
      length: number
      numberOfChannels: number
      sampleRate: number
      samples: Float32Array
      constructor(options: { length: number; numberOfChannels: number; sampleRate: number }) {
        this.length = options.length
        this.numberOfChannels = options.numberOfChannels
        this.sampleRate = options.sampleRate
        this.samples = new Float32Array(options.length)
      }
      copyToChannel(samples: Float32Array): void { this.samples.set(samples) }
      getChannelData(): Float32Array { return this.samples }
    })
    await chooseFile()
    const start = container.querySelector<HTMLInputElement>('input.audio-time-input')!
    start.value = '00:10.125'
    start.dispatchEvent(new Event('input', { bubbles: true }))
    start.dispatchEvent(new Event('change', { bubbles: true }))
    await nextTick()
    Array.from(container.querySelectorAll('button')).find((button) => button.textContent?.includes('Применить фрагмент'))!.click()
    expect(mocks.prepared).toHaveBeenCalledOnce()
    const wav = mocks.prepared.mock.calls[0]![0]
    const header = new DataView(await wav.arrayBuffer())
    expect(header.getUint32(40, true)).toBe(100 * 30 * 2)
    expect(header.getUint32(24, true)).toBe(100)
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
    expect(mocks.player.play).toHaveBeenLastCalledWith(0)
    expect(button.getAttribute('aria-label')).toBe('Пауза')

    mocks.state.currentTime = 5
    button.click()
    await nextTick()
    expect(mocks.player.pause).toHaveBeenCalledOnce()
    expect(button.getAttribute('aria-label')).toBe('Прослушать фрагмент')

    button.click()
    await nextTick()
    expect(mocks.player.play).toHaveBeenLastCalledWith(5)

    mocks.state.currentTime = 30
    mocks.state.events.timeupdate?.(30)
    await nextTick()
    expect(mocks.player.pause).toHaveBeenCalledTimes(2)
    expect(button.getAttribute('aria-label')).toBe('Прослушать фрагмент')

    button.click()
    await nextTick()
    expect(mocks.player.play).toHaveBeenLastCalledWith(0)
  })

  it('uses space for preview only when audio is ready and focus is outside controls and dialogs', async () => {
    expect(pressSpace().defaultPrevented).toBe(false)
    await chooseFile()

    expect(pressSpace(container.querySelector('.audio-time-input')!).defaultPrevented).toBe(false)
    expect(pressSpace(container.querySelector('button[aria-keyshortcuts]')!).defaultPrevented).toBe(false)
    selectFile()
    await nextTick()
    const dialog = document.querySelector('dialog[open]')
    expect(dialog).not.toBeNull()
    expect(pressSpace().defaultPrevented).toBe(false)
    dialog?.querySelector<HTMLButtonElement>('button')?.click()
    await nextTick()
    expect(mocks.player.play).not.toHaveBeenCalled()

    expect(pressSpace().defaultPrevented).toBe(true)
    expect(mocks.player.play).toHaveBeenCalledOnce()
    expect(pressSpace(document.body, true).defaultPrevented).toBe(true)
    expect(mocks.player.pause).not.toHaveBeenCalled()
    expect(pressSpace().defaultPrevented).toBe(true)
    expect(mocks.player.pause).toHaveBeenCalledOnce()
  })

  it('seeks to the new start during dragging and stops at the new end', async () => {
    await chooseFile()
    pressSpace()
    mocks.region.start = 10.1234
    mocks.region.end = 40.1234
    mocks.regionEvents['region-update']?.(mocks.region)
    await nextTick()

    expect(mocks.player.setTime).toHaveBeenLastCalledWith(10.1234)
    expect(mocks.player.pause).not.toHaveBeenCalled()
    expect(container.textContent).toContain('Позиция 00:10.123')
    mocks.state.events.timeupdate?.(20)
    expect(mocks.player.pause).not.toHaveBeenCalled()
    mocks.state.events.timeupdate?.(40.2)
    expect(mocks.player.pause).toHaveBeenCalledOnce()
    expect(mocks.player.setTime).toHaveBeenLastCalledWith(40.1234)

    mocks.region.start = 12.5678
    mocks.region.end = 42.5678
    mocks.regionEvents['region-update']?.(mocks.region)
    expect(mocks.player.setTime).toHaveBeenLastCalledWith(12.5678)
    expect(mocks.player.play).toHaveBeenCalledOnce()
    pressSpace()
    expect(mocks.player.play).toHaveBeenLastCalledWith(12.5678)
  })

  it('uses the shared volume and keeps it when selecting another file', async () => {
    expect(container.querySelector('.volume-control')).toBeNull()
    await chooseFile()
    const volume = container.querySelector<HTMLInputElement>('.volume-panel input')!
    const sound = container.querySelector<HTMLButtonElement>('.volume-button')!
    volume.value = '0.35'
    volume.dispatchEvent(new Event('input'))
    await nextTick()
    expect(mocks.player.setVolume).toHaveBeenLastCalledWith(0.35)
    sound.click()
    await nextTick()
    expect(mocks.player.setVolume).toHaveBeenLastCalledWith(0)
    sound.click()
    await nextTick()
    expect(mocks.player.setVolume).toHaveBeenLastCalledWith(0.35)

    await chooseFile()
    expect(mocks.player.setVolume).toHaveBeenLastCalledWith(0.35)
  })

  it('updates the displayed boundaries when the selection moves', async () => {
    await chooseFile()
    mocks.region.start = 10
    mocks.region.end = 40
    mocks.regionEvents['region-update']?.(mocks.region)
    await nextTick()
    expect(container.textContent).toContain('30 сек.')
    expect(container.querySelector<HTMLInputElement>('input.audio-time-input')?.value).toBe('00:10.0')
    expect(container.querySelector('output')?.textContent).toBe('00:40.0')
    const start = container.querySelector<HTMLInputElement>('input.audio-time-input')!
    start.value = '00:30.001'
    start.dispatchEvent(new Event('input', { bubbles: true }))
    start.dispatchEvent(new Event('change', { bubbles: true }))
    await nextTick()
    expect(container.textContent).toContain('30-секундный фрагмент помещался внутри файла')
    expect(mocks.region.end).toBe(40)
    start.value = '00:30.0'
    start.dispatchEvent(new Event('input', { bubbles: true }))
    start.dispatchEvent(new Event('change', { bubbles: true }))
    await nextTick()
    expect(mocks.region.start).toBe(30)
    expect(mocks.region.end).toBe(60)
    expect(mocks.player.setTime).toHaveBeenLastCalledWith(30)
  })

  it('can pause playback even when a boundary field is invalid', async () => {
    await chooseFile()
    const button = container.querySelector<HTMLButtonElement>('button[aria-label="Прослушать фрагмент"]')!
    button.click()
    await nextTick()
    const start = container.querySelector<HTMLInputElement>('input.audio-time-input')!
    start.value = '01:00.0'
    start.dispatchEvent(new Event('input', { bubbles: true }))
    await nextTick()
    button.click()
    expect(mocks.player.pause).toHaveBeenCalledOnce()
  })

  it('validates time format and adjusts the selection in tenths of a second', async () => {
    await chooseFile()
    const start = container.querySelector<HTMLInputElement>('input.audio-time-input')!
    start.value = '00:60.0'
    start.dispatchEvent(new Event('input', { bubbles: true }))
    start.dispatchEvent(new Event('change', { bubbles: true }))
    await nextTick()
    expect(container.textContent).toContain('формате мм:сс.д')
    expect(mocks.region.end).toBe(30)
    start.value = '00:20.125'
    start.dispatchEvent(new Event('input', { bubbles: true }))
    start.dispatchEvent(new Event('change', { bubbles: true }))
    await nextTick()
    expect(mocks.region.start).toBe(20.125)
    expect(mocks.region.end).toBe(50.125)
    container.querySelector<HTMLButtonElement>('button[aria-label="Увеличить начало на 0,1 секунды"]')!.click()
    await nextTick()
    expect(mocks.region.start).toBe(20.225)
    expect(mocks.region.end).toBe(50.225)
    expect(start.value).toBe('00:20.225')
  })
})
