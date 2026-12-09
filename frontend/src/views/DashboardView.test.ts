// @vitest-environment happy-dom
import { createApp, type App } from 'vue'
import { createPinia, setActivePinia } from 'pinia'
import { createMemoryHistory, createRouter } from 'vue-router'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { useQuizStore } from '../stores/quiz'
import DashboardView from './DashboardView.vue'

let app: App
let container: HTMLDivElement

async function mount(): Promise<void> {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/', name: 'home', component: { template: '<div />' } },
      { path: '/dashboard', name: 'dashboard', component: DashboardView },
      { path: '/profile', name: 'my-profile', component: { template: '<div />' } },
      { path: '/login', name: 'login', component: { template: '<div />' } },
      { path: '/quizzes', name: 'quizzes', component: { template: '<div />' } },
      { path: '/new', name: 'quiz-create', component: { template: '<div />' } },
      { path: '/quizzes/:id/attempts', name: 'quiz-attempts', component: { template: '<div />' } },
    ],
  })
  await router.push('/dashboard')
  await router.isReady()
  container = document.createElement('div')
  document.body.appendChild(container)
  app = createApp({ template: '<RouterView />' }).use(router)
  app.use(pinia)
  app.mount(container)
}

const pinia = createPinia()
afterEach(() => {
  app?.unmount()
  container?.remove()
  vi.restoreAllMocks()
})

describe('dashboard statistics', () => {
  it('displays statistics without a recent attempts list', async () => {
    setActivePinia(pinia)
    vi.spyOn(useQuizStore(), 'loadStatistics').mockResolvedValue({
      quiz_count: 2, attempt_count: 3, correct_percentage: 67,
      recent_attempts: [{ id: 1, quiz_id: 7, quiz_title: 'Музыка', user_name: 'Игрок', score: 2, total: 3, created_at: '2026-12-07T10:00:00Z' }],
    })
    await mount()
    await vi.waitFor(() => expect(container.textContent).toContain('67%'))
    expect(container.querySelector('a[href="/profile"]')?.textContent).toContain('Мой профиль')
    expect(container.querySelectorAll('.dashboard-stat')[1]?.textContent).toContain('3')
    expect(container.querySelectorAll('.dashboard-stat')[1]?.textContent).toContain('Прохождения ваших квизов')
    expect(container.textContent).toContain('Результаты игроков, прошедших созданные вами квизы.')
    expect(container.textContent).not.toContain('Последние прохождения')
    expect(container.querySelector('a[href="/quizzes/7/attempts"]')).toBeNull()
    expect(container.textContent).not.toContain('Ваша коллекция')
  })

  it('retries errors without displaying a zero percentage or an empty history message', async () => {
    setActivePinia(pinia)
    vi.spyOn(useQuizStore(), 'loadStatistics').mockRejectedValueOnce(new Error('offline')).mockResolvedValueOnce({
      quiz_count: 0, attempt_count: 0, correct_percentage: null, recent_attempts: [],
    })
    await mount()
    await vi.waitFor(() => expect(container.textContent).toContain('Не удалось загрузить статистику'))
    Array.from(container.querySelectorAll('button')).find((button) => button.textContent?.includes('Повторить'))!.click()
    await vi.waitFor(() => expect(container.textContent).toContain('—'))
    expect(container.textContent).not.toContain('0%')
    expect(container.textContent).not.toContain('Завершённых прохождений пока нет')
  })
})
