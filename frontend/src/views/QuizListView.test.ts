// @vitest-environment happy-dom
import { createApp, nextTick } from 'vue'
import { createPinia, setActivePinia } from 'pinia'
import { createMemoryHistory, createRouter } from 'vue-router'
import { describe, expect, it, vi } from 'vitest'
import { useQuizStore } from '../stores/quiz'
import QuizListView from './QuizListView.vue'

describe('quiz deletion', () => {
  it('deletes only after confirmation', async () => {
    const pinia = createPinia()
    setActivePinia(pinia)
    const store = useQuizStore()
    store.quizzes = [{ id: 7, title: 'Квиз', description: null }]
    vi.spyOn(store, 'loadList').mockResolvedValue()
    const remove = vi.spyOn(store, 'remove').mockResolvedValue()
    const router = createRouter({
      history: createMemoryHistory(),
      routes: [
        { path: '/', component: QuizListView },
        { path: '/new', name: 'quiz-create', component: { template: '<div />' } },
        { path: '/:id/play', name: 'quiz-play', component: { template: '<div />' } },
        { path: '/:id/attempts', name: 'quiz-attempts', component: { template: '<div />' } },
        { path: '/:id/edit', name: 'quiz-edit', component: { template: '<div />' } },
      ],
    })
    await router.push('/')
    await router.isReady()
    const container = document.createElement('div')
    document.body.appendChild(container)
    const app = createApp({ template: '<RouterView />' }).use(pinia).use(router)
    app.mount(container)
    await vi.waitFor(() => expect(container.querySelector('button.danger-link')).not.toBeNull())
    const deleteButton = container.querySelector<HTMLButtonElement>('button.danger-link')!
    deleteButton.click()
    await nextTick()
    document.querySelector<HTMLButtonElement>('dialog button')!.click()
    await nextTick()
    expect(remove).not.toHaveBeenCalled()
    deleteButton.click()
    await nextTick()
    document.querySelectorAll<HTMLButtonElement>('dialog button')[1]!.click()
    await vi.waitFor(() => expect(remove).toHaveBeenCalledWith(7))
    app.unmount()
    container.remove()
  })
})
