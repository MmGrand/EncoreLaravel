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
      { path: '/profile/:id', name: 'profile', component: { template: '<h1>Профиль игрока</h1>' } },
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
      data: [{ id: number, place: 1, user_name: 'Игрок', profile_id: number === 2 ? 8 : null, avatar_key: number === 2 ? 'vinyl' : null, is_current_user: number === 2, score: 3, total: 4, duration_ms: 12345, average_duration_ms: 3100 }],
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
  it('shows places, average time, avatars and the current player across pages', async () => {
    vi.mocked(api.get).mockResolvedValueOnce(page(1)).mockResolvedValueOnce(page(2))
    await mount()
    await vi.waitFor(() => expect(container.textContent).toContain('3,1 с'))
    expect(container.querySelector('[aria-label="Место 1"]')).not.toBeNull()
    expect(container.querySelector('img')?.src).toContain('/avatars/mascot.webp')
    expect(container.querySelector('a[href^="/profile/"]')).toBeNull()
    Array.from(container.querySelectorAll('button')).find(button => button.textContent?.includes('Далее'))!.click()
    await vi.waitFor(() => expect(container.textContent).toContain('Страница 2 из 2'))
    expect(api.get).toHaveBeenLastCalledWith('/quizzes/9/leaderboard', { params: { page: 2 } })
    expect(container.querySelector('[aria-label="Место 1"]')).not.toBeNull()
    expect(container.querySelector('img')?.src).toContain('/avatars/vinyl.webp')
    expect(container.textContent).toContain('Вы')
    const player = container.querySelector<HTMLAnchorElement>('a[href="/profile/8"]')!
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
