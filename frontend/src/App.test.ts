// @vitest-environment happy-dom
import { createApp, nextTick } from 'vue'
import { createPinia, setActivePinia } from 'pinia'
import { createMemoryHistory, createRouter } from 'vue-router'
import { describe, expect, it } from 'vitest'
import App from './App.vue'
import { useAuthStore } from './stores/auth'
import { useSoundStore } from './stores/sound'

describe('app navigation', () => {
  it('switches between guest and authenticated links', async () => {
    const pinia = createPinia()
    setActivePinia(pinia)
    const router = createRouter({
      history: createMemoryHistory(),
      routes: [
        { path: '/', name: 'home', component: { template: '<div />' } },
        { path: '/login', name: 'login', component: { template: '<div />' } },
        { path: '/register', name: 'register', component: { template: '<div />' } },
        { path: '/quizzes', name: 'quizzes', component: { template: '<div />' } },
      ],
    })
    await router.push('/login')
    await router.isReady()
    const container = document.createElement('div')
    document.body.appendChild(container)
    const app = createApp(App)
    app.use(pinia)
    app.use(router)
    app.mount(container)

    expect(container.querySelector('nav')?.textContent).toContain('Регистрация')
    expect(container.querySelector('.shell-header .volume-control')).toBeNull()
    const volumeButton = container.querySelector<HTMLButtonElement>('.volume-button')
    const volumeInput = container.querySelector<HTMLInputElement>('.volume-panel input')
    expect(volumeButton).not.toBeNull()
    expect(volumeInput).not.toBeNull()
    volumeButton?.click()
    await nextTick()
    expect(volumeButton?.getAttribute('aria-expanded')).toBe('true')
    if (volumeInput) {
      volumeInput.value = '0.5'
      volumeInput.dispatchEvent(new Event('input'))
    }
    expect(useSoundStore().volume).toBe(0.5)

    useAuthStore().user = { id: 1, name: 'Тест', email: 'test@example.test' }
    await nextTick()
    expect(container.querySelector('nav')?.textContent).toContain('Мои квизы')
    expect(container.querySelector('nav')?.textContent).not.toContain('Регистрация')

    app.unmount()
    container.remove()
  })
})
