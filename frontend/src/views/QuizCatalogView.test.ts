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
        creator_profile_id: 7,
      }, {
        id: 13,
        title: 'Другой квиз',
        description: null,
        is_published: true,
        creator_name: 'Закрытый автор',
        creator_profile_id: null,
        publication_mode: 'ranked',
        has_result: true,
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
        { path: '/profile/:id', name: 'profile', component: { template: '<div>Профиль</div>' } },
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
    expect(container.textContent).toContain('Закрытый автор')
    expect(container.querySelectorAll('a[href^="/profile/"]')).toHaveLength(1)
    const author = container.querySelector<HTMLAnchorElement>('a[href="/profile/7"]')!
    expect(author.textContent).toBe('Автор')
    const leaderboard = Array.from(container.querySelectorAll('a')).find(link => link.textContent?.trim() === 'Турнирная таблица')!
    expect(leaderboard.getAttribute('href')).toBe('/quizzes/12/leaderboard')
    const playLink = container.querySelector<HTMLAnchorElement>('a.button-primary')!
    expect(playLink.parentElement?.classList.contains('quiz-card-actions')).toBe(true)
    expect(container.querySelector('a[href="/quizzes/13/play"]')?.textContent).toBe('Мой результат')
    playLink.click()
    await vi.waitFor(() => expect(router.currentRoute.value.name).toBe('quiz-play'))
    expect(router.currentRoute.value.params.id).toBe('12')
    await router.push('/catalog')
    await vi.waitFor(() => expect(container.querySelector('a[href="/profile/7"]')).not.toBeNull())
    container.querySelector<HTMLAnchorElement>('a[href="/profile/7"]')!.click()
    await vi.waitFor(() => expect(router.currentRoute.value.fullPath).toBe('/profile/7'))

    app.unmount()
    container.remove()
  })
})
