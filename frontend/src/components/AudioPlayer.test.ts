// @vitest-environment happy-dom
import { createApp, h, nextTick, ref, type App } from 'vue'
import { createPinia, setActivePinia } from 'pinia'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { api } from '../lib/api'
import AudioPlayer from './AudioPlayer.vue'
import { useSoundStore } from '../stores/sound'

vi.mock('../lib/api', () => ({ api: { post: vi.fn() } }))

let app: App
let container: HTMLDivElement
const audio = ref<Blob | null>(null)

beforeEach(() => {
  vi.clearAllMocks()
  localStorage.clear()
  const pinia = createPinia()
  setActivePinia(pinia)
  audio.value = null
  vi.spyOn(HTMLMediaElement.prototype, 'play').mockResolvedValue()
  vi.spyOn(HTMLMediaElement.prototype, 'pause').mockImplementation(() => {})
  vi.spyOn(HTMLMediaElement.prototype, 'load').mockImplementation(() => {})
  vi.spyOn(URL, 'createObjectURL').mockReturnValue('blob:prepared')
  vi.spyOn(URL, 'revokeObjectURL').mockImplementation(() => {})
  container = document.createElement('div')
  document.body.appendChild(container)
  app = createApp({ setup: () => () => h(AudioPlayer, { savedPath: 'quiz-audio/saved.wav', audio: audio.value }) })
  app.use(pinia)
  app.mount(container)
})

afterEach(() => {
  app.unmount()
  container.remove()
  vi.restoreAllMocks()
})

describe('audio player', () => {
  it('fetches a fresh URL after playback fails', async () => {
    vi.mocked(api.post).mockResolvedValue({ data: { playback_url: 'https://storage.test/signed' } })
    vi.mocked(HTMLMediaElement.prototype.play).mockRejectedValueOnce(new Error('expired'))
    const play = container.querySelector<HTMLButtonElement>('button')!
    play.click()
    await vi.waitFor(() => expect(container.textContent).toContain('Попробуйте ещё раз'))
    play.click()
    await vi.waitFor(() => expect(api.post).toHaveBeenCalledTimes(2))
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

  it('applies shared volume to the result player immediately', async () => {
    const player = container.querySelector<HTMLAudioElement>('audio')!
    useSoundStore().setVolume(0.25)
    await nextTick()
    expect(player.volume).toBe(0.25)
  })
})
