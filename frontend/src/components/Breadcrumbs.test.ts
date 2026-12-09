// @vitest-environment happy-dom
import { createApp } from 'vue'
import { createMemoryHistory, createRouter } from 'vue-router'
import { describe, expect, it } from 'vitest'
import Breadcrumbs from './Breadcrumbs.vue'

describe('breadcrumbs', () => {
  it('renders linked parent pages and marks the current page', async () => {
    const router = createRouter({
      history: createMemoryHistory(),
      routes: [
        { path: '/', component: { template: '<div />' } },
        { path: '/quizzes', component: { template: '<div />' } },
        { path: '/quizzes/new', component: { template: '<div />' } },
      ],
    })
    await router.push('/quizzes/new')
    await router.isReady()
    const container = document.createElement('div')
    document.body.appendChild(container)
    const app = createApp(Breadcrumbs, {
      items: [
        { label: 'Мои квизы', to: { path: '/quizzes', query: { search: 'encore' } } },
        { label: 'Новый квиз' },
      ],
    }).use(router)
    app.mount(container)

    expect(container.querySelector('nav[aria-label="Хлебные крошки"]')).not.toBeNull()
    expect(Array.from(container.querySelectorAll('a'), (link) => [link.textContent, link.getAttribute('href')]))
      .toEqual([['Главная', '/'], ['Мои квизы', '/quizzes?search=encore']])
    expect(container.querySelector('[aria-current="page"]')?.textContent).toBe('Новый квиз')

    app.unmount()
    container.remove()
  })
})
