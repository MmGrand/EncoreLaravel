// @vitest-environment happy-dom
import { createApp } from 'vue'
import { createPinia, setActivePinia } from 'pinia'
import { createMemoryHistory, createRouter } from 'vue-router'
import { describe, expect, it, vi } from 'vitest'
import { useQuizStore } from '../stores/quiz'
import MyQuizAttemptsView from './MyQuizAttemptsView.vue'

describe('quiz attempt history', () => {
  it('switches between personal and creator history tabs and supports keyboard navigation', async () => {
    const pinia = createPinia()
    setActivePinia(pinia)
    const store = useQuizStore()
    const load = vi.spyOn(store, 'loadMyAttempts')
      .mockResolvedValueOnce({
        data: [{ id: 1, quiz_id: 9, quiz_title: 'Музыка', score: 2, total: 3, created_at: '2026-12-07T10:00:00.000000Z' }],
        meta: { current_page: 1, last_page: 2, total: 2 },
      })
      .mockResolvedValueOnce({
        data: [{ id: 2, quiz_id: 9, quiz_title: 'Музыка', result_available: false, score: 3, total: 3, created_at: '2026-12-07T11:00:00.000000Z' }],
        meta: { current_page: 2, last_page: 2, total: 2 },
      })
    vi.spyOn(store, 'loadStatistics').mockResolvedValue({
      quiz_count: 1,
      attempt_count: 1,
      correct_percentage: 67,
      recent_attempts: [{ id: 3, quiz_id: 12, quiz_title: 'Рок-квиз', user_name: 'Игрок', score: 2, total: 3, created_at: '2026-12-07T12:00:00.000000Z' }],
    })
    const router = createRouter({
      history: createMemoryHistory(),
      routes: [
        { path: '/my-attempts', name: 'my-attempts', component: MyQuizAttemptsView },
        { path: '/catalog', name: 'quiz-catalog', component: { template: '<div />' } },
        { path: '/quizzes/:id/attempts', name: 'quiz-attempts', component: { template: '<div />' } },
        { path: '/quizzes/:id/play', name: 'quiz-play', component: { template: '<div />' } },
      ],
    })
    await router.push('/my-attempts')
    await router.isReady()
    const container = document.createElement('div')
    document.body.appendChild(container)
    const app = createApp({ template: '<RouterView />' }).use(pinia).use(router)
    app.mount(container)

    await vi.waitFor(() => expect(container.querySelector('#player-attempts-panel tbody')?.textContent).toContain('2 из 3'))
    expect(container.textContent).toContain('История прохождений')
    const [playerTab, creatorTab] = Array.from(container.querySelectorAll<HTMLButtonElement>('[role="tab"]'))
    const playerPanel = container.querySelector<HTMLElement>('#player-attempts-panel')!
    const creatorPanel = container.querySelector<HTMLElement>('#creator-attempts-panel')!
    expect(playerTab.getAttribute('aria-selected')).toBe('true')
    expect(playerPanel.style.display).not.toBe('none')
    expect(playerPanel.querySelector('a[href="/quizzes/9/play"]')?.textContent).toBe('Музыка')
    expect(creatorPanel.style.display).toBe('none')

    creatorTab.click()
    await vi.waitFor(() => expect(creatorPanel.style.display).not.toBe('none'))
    expect(creatorTab.getAttribute('aria-selected')).toBe('true')
    expect(container.querySelector<HTMLAnchorElement>('a[href="/quizzes/12/attempts"]')?.textContent).toContain('Рок-квиз')
    expect(Array.from(creatorPanel.querySelectorAll('th'), header => header.textContent)).toEqual(['Квиз', 'Игрок', 'Результат', 'Дата'])
    expect(creatorPanel.querySelector('tbody')?.textContent).toContain('Игрок')

    creatorTab.dispatchEvent(new KeyboardEvent('keydown', { key: 'ArrowLeft', bubbles: true }))
    await vi.waitFor(() => expect(playerTab.getAttribute('aria-selected')).toBe('true'))
    expect(playerPanel.style.display).not.toBe('none')
    expect(creatorPanel.style.display).toBe('none')

    Array.from(container.querySelectorAll('button')).find((button) => button.textContent?.includes('Далее'))!.click()
    await vi.waitFor(() => expect(playerPanel.querySelector('tbody')?.textContent).toContain('3 из 3'))
    expect(playerPanel.querySelector('a[href="/quizzes/9/play"]')).toBeNull()
    expect(load).toHaveBeenLastCalledWith(2)
    expect(router.currentRoute.value.query.page).toBe('2')

    app.unmount()
    container.remove()
  })
})
