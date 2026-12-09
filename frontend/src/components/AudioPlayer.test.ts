// @vitest-environment happy-dom
import { createApp, h, nextTick, ref, type App } from 'vue'
import { createPinia, setActivePinia } from 'pinia'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { api } from '../lib/api'
import AudioPlayer from './AudioPlayer.vue'

vi.mock('../lib/api', () => ({ api: { post: vi.fn() } }))

let app: App
let container: HTMLDivElement
const audio = ref<Blob | null>(null)
const beforePlay = ref<(() => Promise<void>) | undefined>()
const started = vi.fn()

beforeEach(() => {
  vi.clearAllMocks()
  localStorage.clear()
  const pinia = createPinia()
  setActivePinia(pinia)
  audio.value = null
  beforePlay.value = undefined
  vi.spyOn(HTMLMediaElement.prototype, 'play').mockResolvedValue()
  vi.spyOn(HTMLMediaElement.prototype, 'pause').mockImplementation(() => {})
  vi.spyOn(HTMLMediaElement.prototype, 'load').mockImplementation(() => {})
  vi.spyOn(URL, 'createObjectURL').mockReturnValue('blob:prepared')
  vi.spyOn(URL, 'revokeObjectURL').mockImplementation(() => {})
  container = document.createElement('div')
  document.body.appendChild(container)
  app = createApp({ setup: () => () => h(AudioPlayer, { savedPath: 'quiz-audio/saved.wav', audio: audio.value, beforePlay: beforePlay.value, onStarted: started }) })
  app.use(pinia)
  app.mount(container)
})

afterEach(() => {
  app.unmount()
  container.remove()
  vi.restoreAllMocks()
})

describe('audio player', () => {
  it('starts the server action before requesting audio and does not play when it fails', async () => {
    let resolveStart: (() => void) | undefined
    beforePlay.value = vi.fn(() => new Promise<void>(resolve => { resolveStart = resolve }))
    vi.mocked(api.post).mockResolvedValue({ data: { playback_url: 'https://storage.test/signed' } })
    await nextTick()
    const play = container.querySelector<HTMLButtonElement>('button')!
    play.click()
    expect(api.post).not.toHaveBeenCalled()
    expect(HTMLMediaElement.prototype.play).not.toHaveBeenCalled()
    resolveStart!()
    await vi.waitFor(() => expect(api.post).toHaveBeenCalledOnce())
    await vi.waitFor(() => expect(HTMLMediaElement.prototype.play).toHaveBeenCalledOnce())

    beforePlay.value = vi.fn().mockRejectedValue(new Error('offline'))
    await nextTick()
    vi.mocked(api.post).mockClear()
    vi.mocked(HTMLMediaElement.prototype.play).mockClear()
    play.click()
    await vi.waitFor(() => expect(container.textContent).toContain('Не удалось воспроизвести аудио'))
    expect(api.post).not.toHaveBeenCalled()
    expect(HTMLMediaElement.prototype.play).not.toHaveBeenCalled()
  })

  it('fetches a fresh URL after playback fails', async () => {
    vi.mocked(api.post).mockResolvedValue({ data: { playback_url: 'https://storage.test/signed' } })
    vi.mocked(HTMLMediaElement.prototype.play).mockRejectedValueOnce(new Error('expired'))
    const play = container.querySelector<HTMLButtonElement>('button')!
    play.click()
    await vi.waitFor(() => expect(container.textContent).toContain('Попробуйте ещё раз'))
    expect(started).not.toHaveBeenCalled()
    play.click()
    await vi.waitFor(() => expect(api.post).toHaveBeenCalledTimes(2))
    expect(started).not.toHaveBeenCalled()
    container.querySelector('audio')!.dispatchEvent(new Event('play'))
    expect(started).toHaveBeenCalledOnce()
  })

  it('plays the local replacement without requesting a server URL and releases it', async () => {
    audio.value = new Blob(['wav'], { type: 'audio/wav' })
    await nextTick()
    container.querySelector<HTMLButtonElement>('button')!.click()
    await vi.waitFor(() => expect(URL.createObjectURL).toHaveBeenCalledOnce())
    expect(api.post).not.toHaveBeenCalled()
    audio.value = null
    await nextTick()
    expect(URL.revokeObjectURL).toHaveBeenCalledWith('blob:prepared')
  })

  it('applies the local volume control to playback immediately', async () => {
    const player = container.querySelector<HTMLAudioElement>('audio')!
    const volume = container.querySelector<HTMLInputElement>('.volume-panel input')!
    const sound = container.querySelector<HTMLButtonElement>('.volume-button')!
    volume.value = '0.25'
    volume.dispatchEvent(new Event('input'))
    await nextTick()
    expect(player.volume).toBe(0.25)
    sound.click()
    await nextTick()
    expect(player.volume).toBe(0)
    sound.click()
    await nextTick()
    expect(player.volume).toBe(0.25)
  })
})
