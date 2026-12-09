// @vitest-environment happy-dom
import { createApp, type App } from 'vue'
import { createPinia } from 'pinia'
import { createMemoryHistory, createRouter } from 'vue-router'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { api } from '../lib/api'
import QuizLeaderboardView from './QuizLeaderboardView.vue'

vi.mock('../lib/api', () => ({ api: { get: vi.fn() } }))

let app: App
let container: HTMLDivElement

async function mount(): Promise<void> {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/quizzes/:id/play', name: 'quiz-play', component: { template: '<div />' } },
      { path: '/quizzes/:id/leaderboard', component: QuizLeaderboardView },
      { path: '/players/:id', name: 'player-profile', component: { template: '<h1>Профиль игрока</h1>' } },
    ],
  })
  await router.push('/quizzes/9/leaderboard')
  await router.isReady()
  container = document.createElement('div')
  document.body.appendChild(container)
  app = createApp({ template: '<RouterView />' }).use(createPinia()).use(router)
  app.mount(container)
}

function page(number: number) {
  return {
    data: {
      data: [{ id: number, place: 1, user_name: 'Игрок', profile_id: number === 2 ? 8 : null, score: 3, total: 4, duration_ms: 12345 }],
      meta: { quiz_title: 'Музыка', current_page: number, last_page: 2, total: 21 },
    },
  }
}

beforeEach(() => vi.clearAllMocks())
afterEach(() => {
  app?.unmount()
  container?.remove()
})

describe('quiz leaderboard', () => {
  it('shows places and precise time across pages', async () => {
    vi.mocked(api.get).mockResolvedValueOnce(page(1)).mockResolvedValueOnce(page(2))
    await mount()
    await vi.waitFor(() => expect(container.textContent).toContain('Время: 12.345 с'))
    expect(container.textContent).toContain('Место 1 · Игрок')
    expect(container.querySelector('a[href^="/players/"]')).toBeNull()
    Array.from(container.querySelectorAll('button')).find(button => button.textContent?.includes('Далее'))!.click()
    await vi.waitFor(() => expect(container.textContent).toContain('Страница 2 из 2'))
    expect(api.get).toHaveBeenLastCalledWith('/quizzes/9/leaderboard', { params: { page: 2 } })
    expect(container.textContent).toContain('Место 1')
    const player = container.querySelector<HTMLAnchorElement>('a[href="/players/8"]')!
    expect(player.textContent).toBe('Игрок')
    player.click()
    await vi.waitFor(() => expect(container.querySelector('h1')?.textContent).toBe('Профиль игрока'))
  })

  it('reports loading errors and retries', async () => {
    vi.mocked(api.get).mockRejectedValueOnce(new Error('offline')).mockResolvedValueOnce({
      data: { data: [], meta: { quiz_title: 'Музыка', current_page: 1, last_page: 1, total: 0 } },
    })
    await mount()
    await vi.waitFor(() => expect(container.querySelector('[role="alert"]')?.textContent).toContain('Не удалось'))
    container.querySelector<HTMLButtonElement>('button')!.click()
    await vi.waitFor(() => expect(container.textContent).toContain('Пока нет рейтинговых результатов'))
  })
})
