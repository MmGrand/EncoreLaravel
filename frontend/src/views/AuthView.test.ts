// @vitest-environment happy-dom
import { createApp, nextTick } from 'vue'
import { createPinia, setActivePinia } from 'pinia'
import { createMemoryHistory, createRouter } from 'vue-router'
import { describe, expect, it, vi } from 'vitest'
import { useAuthStore } from '../stores/auth'
import AuthView from './AuthView.vue'

describe('authentication form validation', () => {
  it('shows accessible errors without submitting invalid registration data', async () => {
    const pinia = createPinia()
    setActivePinia(pinia)
    const auth = useAuthStore()
    const register = vi.spyOn(auth, 'register')
    const router = createRouter({
      history: createMemoryHistory(),
      routes: [
        { path: '/register', name: 'register', component: AuthView, props: { mode: 'register' } },
        { path: '/login', name: 'login', component: AuthView, props: { mode: 'login' } },
        { path: '/', name: 'home', component: { template: '<div />' } },
      ],
    })
    await router.push('/register')
    await router.isReady()
    const container = document.createElement('div')
    document.body.appendChild(container)
    const app = createApp({ template: '<RouterView />' }).use(pinia).use(router)
    app.mount(container)
    const form = container.querySelector('form')!
    form.dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }))
    await nextTick()
    expect(container.textContent).toContain('Укажите имя')
    expect(document.activeElement).toBe(form.elements.namedItem('name'))
    expect(container.querySelector('[name="email"]')?.getAttribute('aria-describedby')).toBe('email-error')
    expect(register).not.toHaveBeenCalled()

    function setValue(name: string, value: string): void {
      const input = form.elements.namedItem(name) as HTMLInputElement
      input.value = value
      input.dispatchEvent(new Event('input', { bubbles: true }))
    }
    setValue('name', 'Тест')
    setValue('email', 'invalid')
    setValue('password', '12345678')
    setValue('passwordConfirmation', '87654321')
    form.dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }))
    await nextTick()
    expect(container.textContent).toContain('Укажите корректную электронную почту')
    expect(container.textContent).toContain('Пароли не совпадают')
    expect(document.activeElement).toBe(form.elements.namedItem('email'))
    expect(register).not.toHaveBeenCalled()

    app.unmount()
    container.remove()
  })

  it('submits valid login credentials', async () => {
    const pinia = createPinia()
    setActivePinia(pinia)
    const login = vi.spyOn(useAuthStore(), 'login').mockResolvedValue()
    const router = createRouter({
      history: createMemoryHistory(),
      routes: [
        { path: '/login', name: 'login', component: AuthView, props: { mode: 'login' } },
        { path: '/register', name: 'register', component: AuthView, props: { mode: 'register' } },
        { path: '/', name: 'home', component: { template: '<div />' } },
        { path: '/quizzes/:id/play', name: 'quiz-play', component: { template: '<div />' } },
      ],
    })
    await router.push('/login?redirect=%2Fquizzes%2F9%2Fplay')
    await router.isReady()
    const container = document.createElement('div')
    document.body.appendChild(container)
    const app = createApp({ template: '<RouterView />' }).use(pinia).use(router)
    app.mount(container)
    for (const [name, value] of [['email', 'test@example.test'], ['password', 'secret']]) {
      const input = container.querySelector<HTMLInputElement>(`[name="${name}"]`)!
      input.value = value!
      input.dispatchEvent(new Event('input', { bubbles: true }))
    }
    container.querySelector('form')!.dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }))
    await vi.waitFor(() => expect(login).toHaveBeenCalledWith({ email: 'test@example.test', password: 'secret' }))
    await vi.waitFor(() => expect(router.currentRoute.value.name).toBe('quiz-play'))
    app.unmount()
    container.remove()
  })
})
