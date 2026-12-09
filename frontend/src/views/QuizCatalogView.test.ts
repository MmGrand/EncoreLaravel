// @vitest-environment happy-dom
import { createApp } from 'vue'
import { createPinia, setActivePinia } from 'pinia'
import { createMemoryHistory, createRouter } from 'vue-router'
import { describe, expect, it, vi } from 'vitest'
import { useQuizStore } from '../stores/quiz'
import QuizCatalogView from './QuizCatalogView.vue'

describe('published quiz catalog', () => {
  it('loads published quizzes and opens the selected quiz', async () => {
    const pinia = createPinia()
    setActivePinia(pinia)
    const store = useQuizStore()
    vi.spyOn(store, 'loadCatalog').mockResolvedValue({
      data: [{
        id: 12,
        title: 'Музыка',
        description: 'Угадайте треки',
        is_published: true,
        creator_name: 'Автор',
      }],
      meta: { current_page: 1, last_page: 1, total: 1 },
    })
    const router = createRouter({
      history: createMemoryHistory(),
      routes: [
        { path: '/catalog', name: 'quiz-catalog', component: QuizCatalogView },
        { path: '/quizzes', name: 'quizzes', component: { template: '<div />' } },
        { path: '/quizzes/:id/play', name: 'quiz-play', component: { template: '<div>Прохождение</div>' } },
        { path: '/quizzes/:id/leaderboard', name: 'quiz-leaderboard', component: { template: '<div>Рейтинг</div>' } },
      ],
    })
    await router.push('/catalog')
    await router.isReady()
    const container = document.createElement('div')
    document.body.appendChild(container)
    const app = createApp({ template: '<RouterView />' }).use(pinia).use(router)
    app.mount(container)

    await vi.waitFor(() => expect(container.textContent).toContain('Музыка'))
    expect(container.textContent).toContain('Автор')
    const leaderboard = Array.from(container.querySelectorAll('a')).find(link => link.textContent?.trim() === 'Турнирная таблица')!
    expect(leaderboard.getAttribute('href')).toBe('/quizzes/12/leaderboard')
    const playLink = container.querySelector<HTMLAnchorElement>('a.button-primary')!
    expect(playLink.parentElement?.classList.contains('quiz-card-actions')).toBe(true)
    playLink.click()
    await vi.waitFor(() => expect(router.currentRoute.value.name).toBe('quiz-play'))
    expect(router.currentRoute.value.params.id).toBe('12')

    app.unmount()
    container.remove()
  })
})
