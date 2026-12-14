// @vitest-environment happy-dom
import { createApp } from 'vue'
import { createPinia, setActivePinia } from 'pinia'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { router } from '../router'
import { useAuthStore } from '../stores/auth'
import { useQuizStore } from '../stores/quiz'

let dispose: (() => void) | undefined

afterEach(() => {
  dispose?.()
  vi.restoreAllMocks()
})

async function mountHome() {
  await router.push('/')
  const container = document.createElement('div')
  document.body.appendChild(container)
  const app = createApp({ template: '<RouterView />' }).use(router)
  app.mount(container)
  dispose = () => {
    app.unmount()
    container.remove()
  }
  return container
}

function prepareStores() {
  const pinia = createPinia()
  setActivePinia(pinia)
  useAuthStore().initialized = true
  return useQuizStore()
}

describe('daily quizzes on the home page', () => {
  it('shows both releases and sends a guest to login with a return link', async () => {
    const store = prepareStores()
    vi.spyOn(store, 'loadDaily').mockResolvedValue({
      date: '2027-01-03',
      next_release_at: '2027-01-04T00:00:00+03:00',
      community: { quiz_id: 23, title: 'Музыка из кино', author: 'Анна' },
      automatic: { quiz_id: 24, title: 'Синти-поп 80-х' },
    })
    const container = await mountHome()

    await vi.waitFor(() => expect(container.textContent).toContain('Синти-поп 80-х'))
    expect(container.textContent).toContain('Музыка из кино')
    expect(container.textContent).toContain('Анна')
    expect(container.querySelector('a[href="/quizzes/24/leaderboard"]')).not.toBeNull()
    container.querySelector<HTMLAnchorElement>('a[href="/quizzes/23/play"]')!.click()
    await vi.waitFor(() => expect(router.currentRoute.value.name).toBe('login'))
    expect(router.currentRoute.value.query.redirect).toBe('/quizzes/23/play')
  })

  it('offers retry on failure and shows each missing release after recovery', async () => {
    const store = prepareStores()
    const load = vi.spyOn(store, 'loadDaily').mockRejectedValueOnce(new Error('Offline')).mockResolvedValue({
      date: '2027-01-03',
      next_release_at: '2027-01-04T00:00:00+03:00',
      community: null,
      automatic: null,
    })
    const container = await mountHome()

    await vi.waitFor(() => expect(container.querySelector('[role="alert"]')?.textContent).toContain('Не удалось'))
    container.querySelector<HTMLButtonElement>('[role="alert"] button')!.click()
    await vi.waitFor(() => expect(container.querySelectorAll('li')).toHaveLength(2))
    expect(Array.from(container.querySelectorAll('li p')).map(item => item.textContent)).toEqual([
      'Выпуск ещё не готов.', 'Выпуск ещё не готов.',
    ])
    expect(load).toHaveBeenCalledTimes(2)
  })
})
