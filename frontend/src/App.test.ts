// @vitest-environment happy-dom
import { createApp, nextTick } from 'vue'
import { createPinia, setActivePinia } from 'pinia'
import { createMemoryHistory, createRouter } from 'vue-router'
import { describe, expect, it } from 'vitest'
import App from './App.vue'
import { useAuthStore } from './stores/auth'

describe('app navigation', () => {
  it('switches between guest and authenticated links', async () => {
    localStorage.clear()
    const pinia = createPinia()
    setActivePinia(pinia)
    const router = createRouter({
      history: createMemoryHistory(),
      routes: [
        { path: '/', name: 'home', component: { template: '<div />' } },
        { path: '/profile/:id', name: 'profile', component: { template: '<div />' } },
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
    expect(container.querySelector('.volume-control')).toBeNull()

    useAuthStore().user = { id: 1, name: 'Тест', email: 'test@example.test' }
    await nextTick()
    expect(container.querySelector('nav')?.textContent).toContain('Мои квизы')
    expect(container.querySelector('nav')?.textContent).not.toContain('Регистрация')
    expect(container.querySelector('.brand')?.getAttribute('href')).toBe('/')
    expect([...container.querySelectorAll('nav a')].map(link => link.textContent))
      .toEqual(['Мои квизы', 'Каталог', 'История', 'Профиль'])
    expect(container.querySelector('nav a:last-child')?.getAttribute('href')).toBe('/profile/1')
    expect(container.querySelector('.shell-header .volume-control')).toBeNull()

    app.unmount()
    container.remove()
  })
})
