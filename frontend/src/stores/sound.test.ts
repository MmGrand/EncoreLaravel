// @vitest-environment happy-dom
import { createPinia, setActivePinia } from 'pinia'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { useSoundStore } from './sound'

beforeEach(() => {
  localStorage.clear()
  setActivePinia(createPinia())
})

afterEach(() => vi.unstubAllGlobals())

describe('shared sound settings', () => {
  it('restores volume, including zero, in a new session', () => {
    useSoundStore().setVolume(0)
    setActivePinia(createPinia())
    expect(useSoundStore().volume).toBe(0)
    useSoundStore().setVolume(0.35)
    setActivePinia(createPinia())
    expect(useSoundStore().volume).toBe(0.35)
  })

  it('keeps volume usable and reports a storage failure', () => {
    vi.stubGlobal('localStorage', {
      getItem: () => { throw new Error('unavailable') },
      setItem: () => { throw new Error('unavailable') },
    })
    const sound = useSoundStore()
    expect(sound.storageError).toContain('прочитать')
    sound.setVolume(0.4)
    expect(sound.volume).toBe(0.4)
    expect(sound.storageError).toContain('сохранить')
  })

  it('restores the last audible level after muting, including after reload', () => {
    const sound = useSoundStore()
    sound.setVolume(0.35)
    sound.toggleMute()
    expect(sound.volume).toBe(0)
    setActivePinia(createPinia())
    const restored = useSoundStore()
    expect(restored.volume).toBe(0)
    restored.toggleMute()
    expect(restored.volume).toBe(0.35)
    restored.setVolume(0)
    restored.toggleMute()
    expect(restored.volume).toBe(0.35)
    restored.setVolume(0.7)
    restored.toggleMute()
    restored.toggleMute()
    expect(restored.volume).toBe(0.7)
  })

  it('uses the default level for a previously saved zero without an audible level', () => {
    localStorage.setItem('encore-volume', '0')
    const sound = useSoundStore()
    sound.toggleMute()
    expect(sound.volume).toBe(1)
  })
})
