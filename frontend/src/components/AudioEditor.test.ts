// @vitest-environment happy-dom
import { createApp, nextTick, type App } from 'vue'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import AudioEditor from './AudioEditor.vue'

const mocks = vi.hoisted(() => {
  const state = {
    playing: false,
    currentTime: 0,
    events: {} as Record<string, (...args: number[]) => void>,
  }
  const region = { id: 'selection', start: 0, end: 30 }
  const regions = {
    addRegion: vi.fn(() => region),
    getRegions: vi.fn(() => [region]),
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
  return { state, region, regions, player }
})

vi.mock('wavesurfer.js', () => ({ default: { create: () => mocks.player } }))
vi.mock('wavesurfer.js/plugins/regions', () => ({ default: { create: () => mocks.regions } }))

let app: App
let container: HTMLDivElement

async function chooseFile(): Promise<void> {
  const input = container.querySelector<HTMLInputElement>('input[type="file"]')!
  const files = new DataTransfer()
  files.items.add(new File(['audio'], 'audio.wav', { type: 'audio/wav' }))
  input.files = files.files
  input.dispatchEvent(new Event('change', { bubbles: true }))
  await vi.waitFor(() => {
    expect(container.textContent).toContain('Прослушать фрагмент')
  })
}

beforeEach(() => {
  vi.clearAllMocks()
  mocks.state.playing = false
  mocks.state.currentTime = 0
  mocks.state.events = {}
  mocks.region.start = 0
  mocks.region.end = 30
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
  app.mount(container)
})

afterEach(() => {
  app.unmount()
  container.remove()
  vi.restoreAllMocks()
  vi.unstubAllGlobals()
})

describe('audio preview', () => {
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
  })

  it('pauses, resumes at the same position, and stops at the selection end', async () => {
    await chooseFile()
    const button = container.querySelector<HTMLButtonElement>('button')!

    button.click()
    await nextTick()
    expect(mocks.player.play).toHaveBeenLastCalledWith(0, 30)
    expect(button.textContent).toContain('Пауза')

    mocks.state.currentTime = 5
    button.click()
    await nextTick()
    expect(mocks.player.pause).toHaveBeenCalledOnce()
    expect(button.textContent).toContain('Прослушать фрагмент')

    button.click()
    await nextTick()
    expect(mocks.player.play).toHaveBeenLastCalledWith(5, 30)

    mocks.state.currentTime = 30
    mocks.state.events.timeupdate?.(30)
    await nextTick()
    expect(mocks.player.pause).toHaveBeenCalledTimes(2)
    expect(button.textContent).toContain('Прослушать фрагмент')

    button.click()
    await nextTick()
    expect(mocks.player.play).toHaveBeenLastCalledWith(0, 30)
  })

  it('applies volume and keeps it when selecting another file', async () => {
    await chooseFile()
    const slider = container.querySelector<HTMLInputElement>('input[type="range"]')!
    slider.value = '0.35'
    slider.dispatchEvent(new Event('input', { bubbles: true }))
    await nextTick()
    expect(mocks.player.setVolume).toHaveBeenLastCalledWith(0.35)

    await chooseFile()
    expect(mocks.player.setVolume).toHaveBeenLastCalledWith(0.35)
  })
})
