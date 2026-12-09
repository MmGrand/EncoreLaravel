// @vitest-environment happy-dom
import { createApp, nextTick } from 'vue'
import { createPinia, setActivePinia } from 'pinia'
import { createMemoryHistory, createRouter } from 'vue-router'
import { describe, expect, it, vi } from 'vitest'
import App from './App.vue'
import { useAuthStore } from './stores/auth'
import { useSoundStore } from './stores/sound'

describe('app navigation', () => {
  it('switches between guest and authenticated links', async () => {
    localStorage.clear()
    const pinia = createPinia()
    setActivePinia(pinia)
    const router = createRouter({
      history: createMemoryHistory(),
      routes: [
        { path: '/', name: 'home', component: { template: '<div />' } },
        { path: '/dashboard', name: 'dashboard', component: { template: '<div />' } },
        { path: '/login', name: 'login', component: { template: '<div />' } },
        { path: '/register', name: 'register', component: { template: '<div />' } },
        { path: '/quizzes', name: 'quizzes', component: { template: '<div />' } },
        { path: '/catalog', name: 'quiz-catalog', component: { template: '<div />' } },
        { path: '/my-attempts', name: 'my-attempts', component: { template: '<div />' } },
      ],
    })
    await router.push('/login?redirect=%2Fquizzes%2F9%2Fplay')
    await router.isReady()
    const container = document.createElement('div')
    document.body.appendChild(container)
    const app = createApp(App)
    app.use(pinia)
    app.use(router)
    app.mount(container)

    expect(container.querySelector('nav')?.textContent).toContain('Регистрация')
    expect(container.querySelector('.brand')?.getAttribute('href')).toBe('/')
    expect(container.querySelector<HTMLAnchorElement>('a[href*="/register"]')?.getAttribute('href'))
      .toBe('/register?redirect=/quizzes/9/play')
    expect(container.querySelector('.shell-header .volume-control')).not.toBeNull()
    const volumeButton = container.querySelector<HTMLButtonElement>('[aria-label="Выключить звук"]')
    const volumeControl = container.querySelector('.volume-control')!
    const volumeInput = container.querySelector<HTMLInputElement>('.volume-panel input')
    expect(volumeButton).not.toBeNull()
    expect(volumeControl.querySelectorAll('button')).toHaveLength(1)
    expect(volumeInput).not.toBeNull()
    if (volumeInput) {
      volumeInput.value = '0.5'
      volumeInput.dispatchEvent(new Event('input'))
    }
    expect(useSoundStore().volume).toBe(0.5)
    await nextTick()
    expect(volumeInput?.style.getPropertyValue('--volume-fill')).toBe('50%')
    volumeControl.dispatchEvent(new PointerEvent('pointerenter', { pointerType: 'mouse' }))
    volumeButton?.dispatchEvent(new PointerEvent('pointerdown', { pointerType: 'mouse', bubbles: true }))
    volumeButton?.click()
    await nextTick()
    expect(volumeControl.classList.contains('is-open')).toBe(true)
    expect(useSoundStore().volume).toBe(0)
    expect(volumeInput?.style.getPropertyValue('--volume-fill')).toBe('0%')
    expect(volumeButton?.getAttribute('aria-label')).toBe('Включить звук')
    expect(volumeButton?.querySelectorAll('path')).toHaveLength(2)
    volumeButton?.click()
    await nextTick()
    expect(useSoundStore().volume).toBe(0.5)
    expect(volumeInput?.style.getPropertyValue('--volume-fill')).toBe('50%')
    expect(volumeButton?.getAttribute('aria-label')).toBe('Выключить звук')
    expect(volumeButton?.querySelectorAll('path')).toHaveLength(3)
    volumeControl.dispatchEvent(new PointerEvent('pointerleave', { pointerType: 'mouse' }))
    await nextTick()
    expect(volumeControl.classList.contains('is-open')).toBe(false)
    volumeControl.dispatchEvent(new PointerEvent('pointerenter', { pointerType: 'touch' }))
    await nextTick()
    expect(volumeControl.classList.contains('is-open')).toBe(false)
    volumeButton?.focus()
    await nextTick()
    expect(volumeControl.classList.contains('is-open')).toBe(true)
    volumeInput?.focus()
    volumeInput?.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }))
    await nextTick()
    expect(volumeControl.classList.contains('is-open')).toBe(false)
    expect(document.activeElement).toBe(volumeButton)

    vi.useFakeTimers()
    volumeButton?.dispatchEvent(new PointerEvent('pointerdown', { pointerType: 'touch', bubbles: true }))
    vi.advanceTimersByTime(600)
    volumeButton?.dispatchEvent(new PointerEvent('pointerup', { pointerType: 'touch', bubbles: true }))
    volumeButton?.click()
    await nextTick()
    expect(volumeControl.classList.contains('is-open')).toBe(true)
    expect(useSoundStore().volume).toBe(0.5)
    document.body.dispatchEvent(new PointerEvent('pointerdown', { pointerType: 'touch', bubbles: true }))
    await nextTick()
    expect(volumeControl.classList.contains('is-open')).toBe(false)
    volumeButton?.dispatchEvent(new PointerEvent('pointerdown', { pointerType: 'touch', bubbles: true }))
    vi.advanceTimersByTime(100)
    volumeButton?.dispatchEvent(new PointerEvent('pointerup', { pointerType: 'touch', bubbles: true }))
    volumeButton?.click()
    await nextTick()
    expect(useSoundStore().volume).toBe(0)
    expect(volumeControl.classList.contains('is-open')).toBe(false)
    vi.useRealTimers()

    useAuthStore().user = { id: 1, name: 'Тест', email: 'test@example.test' }
    await nextTick()
    expect(container.querySelector('nav')?.textContent).toContain('Мои квизы')
    expect(container.querySelector('nav')?.textContent).not.toContain('Регистрация')
    expect(container.querySelector('.brand')?.getAttribute('href')).toBe('/')
    expect(container.querySelector('nav a[href="/dashboard"]')?.textContent).toBe('Кабинет')

    app.unmount()
    container.remove()
  })
})
