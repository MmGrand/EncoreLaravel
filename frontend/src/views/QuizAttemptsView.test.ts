// @vitest-environment happy-dom
import { createApp, nextTick, type App } from 'vue'
import { createPinia } from 'pinia'
import { createMemoryHistory, createRouter } from 'vue-router'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { api } from '../lib/api'
import QuizAttemptsView from './QuizAttemptsView.vue'

vi.mock('../lib/api', () => ({ api: { get: vi.fn() } }))

let app: App
let container: HTMLDivElement

async function mount(): Promise<void> {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/quizzes', name: 'quizzes', component: { template: '<div />' } },
      { path: '/my/attempts', name: 'my-attempts', component: { template: '<div />' } },
      { path: '/quizzes/:id/attempts', component: QuizAttemptsView },
    ],
  })
  await router.push('/quizzes/9/attempts')
  await router.isReady()
  container = document.createElement('div')
  document.body.appendChild(container)
  app = createApp({ template: '<RouterView />' }).use(createPinia()).use(router)
  app.mount(container)
}

function history(page: number) {
  return {
    data: {
      data: [{ id: page, user_name: 'Музыкальный игрок', score: page, total: 3, created_at: '2026-12-07T10:00:00.000000Z' }],
      meta: { quiz_title: 'Музыка', current_page: page, last_page: 2, total: 2 },
    },
  }
}

beforeEach(() => vi.clearAllMocks())
afterEach(() => {
  app?.unmount()
  container?.remove()
})

describe('quiz attempt history', () => {
  it('displays results and loads the next page', async () => {
    vi.mocked(api.get).mockResolvedValueOnce(history(1)).mockResolvedValueOnce(history(2))
    await mount()
    await vi.waitFor(() => expect(container.querySelector('tbody')?.textContent).toContain('1 из 3'))
    expect(container.textContent).toContain('Музыкальный игрок')
    expect(container.textContent).toContain('Музыка')
    const next = Array.from(container.querySelectorAll('button')).find((button) => button.textContent?.includes('Далее'))!
    next.click()
    await vi.waitFor(() => expect(container.querySelector('tbody')?.textContent).toContain('2 из 3'))
    expect(api.get).toHaveBeenLastCalledWith('/quizzes/9/attempts', { params: { page: 2 } })
    const updatedNext = Array.from(container.querySelectorAll('button')).find((button) => button.textContent?.includes('Далее'))!
    expect(updatedNext.disabled).toBe(true)
  })

  it('shows an error and retries into an empty history', async () => {
    vi.mocked(api.get).mockRejectedValueOnce(new Error('offline')).mockResolvedValueOnce({
      data: { data: [], meta: { quiz_title: 'Музыка', current_page: 1, last_page: 1, total: 0 } },
    })
    await mount()
    await vi.waitFor(() => expect(container.querySelector('[role="alert"]')?.textContent).toContain('Не удалось'))
    container.querySelector<HTMLButtonElement>('button')!.click()
    await nextTick()
    await vi.waitFor(() => expect(container.textContent).toContain('пока нет завершённых прохождений'))
  })

  it('explains that the history is owner-only when the API denies access', async () => {
    vi.mocked(api.get).mockRejectedValueOnce({ isAxiosError: true, response: { status: 404 } })
    await mount()
    await vi.waitFor(() => expect(container.querySelector('[role="alert"]')?.textContent).toContain('только его автору'))
    expect(container.textContent).not.toContain('Не удалось')
    expect(container.querySelector('a[href="/my/attempts"]')).not.toBeNull()
  })
})
